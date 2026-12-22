<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;
use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\RubricDefinitionVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Convertit la composition en document ; seules les valeurs modifiées créent une version. */
final class RevisionStore
{
    public function read(DocumentRevision $revision, bool $withDeletions = true, ?array $reference = null): DocumentContent
    {
        $tree = $this->manifestTree($revision->entries()->get()->toArray(), $revision->metadata_snapshot);
        if ($withDeletions && $revision->hasComparisonReference()) {
            $reference ??= $this->reference($revision);
            $events = $revision->changes()->where('operation', 'deleted')->get()->keyBy('element_id');
            $removedVersions = $this->versions($events->pluck('previous_version_id')->filter()->all());
            $removedDefinitions = $this->definitions($removedVersions);
            $removedByParent = $events->reject(fn (DocumentChange $event): bool => $event->details['deleted_individually'] ?? false)
                ->groupBy(fn (DocumentChange $event): string => $event->details['previous_parent'] ?? '');
            $merge = function (array $current, array $before, string $children, ?string $removedParent = null) use (&$merge, $events, $removedVersions, $removedDefinitions, $removedByParent): array {
                // Un enfant ajoute reste restaurable quand seule la suppression du parent l'a retire.
                if ($removedParent !== null) {
                    $known = array_column($before, null, 'id');
                    foreach ($removedByParent[$removedParent] ?? [] as $event) {
                        if (isset($known[$event->element_id])) {
                            continue;
                        }
                        $version = $removedVersions[$event->previous_version_id ?? ''] ?? null;
                        if (! $version) {
                            continue;
                        }
                        $child = ['id' => $event->element_id, ...$version->payload];
                        if ($version->definition_version_id !== null) {
                            $child['definition'] = $removedDefinitions[$version->definition_version_id]->definition;
                        }
                        if (isset($child['type'])) {
                            $child['rubrics'] = [];
                        }
                        $before[] = $child;
                    }
                }
                $rows = array_column($current, null, 'id');
                foreach ($before as $position => $node) {
                    if (! isset($rows[$node['id']])) {
                        $event = $events[$node['id']] ?? null;
                        $version = $removedVersions[$event?->previous_version_id ?? ''] ?? null;
                        if ($version) {
                            $node = [...$node, ...$version->payload];
                            if ($version->definition_version_id !== null) {
                                $node['definition'] = $removedDefinitions[$version->definition_version_id]->definition;
                            }
                        }
                        if (isset($node['type'])) {
                            foreach ($node['type']['rubrics'] ?? [] as $key => $configured) {
                                if (isset($configured['definition_version_id'])) {
                                    $node['type']['rubrics'][$key] = $removedDefinitions[$configured['definition_version_id']]->definition;
                                }
                            }
                        }
                        $node = [...$node, 'deleted_at' => $event?->created_at?->toIso8601String() ?? now()->toIso8601String(), 'deleted_by' => $event?->author_id, 'deleted_individually' => (bool) ($event?->details['deleted_individually'] ?? false)];
                        array_splice($current, min($position, count($current)), 0, [$node]);
                    }
                }
                $beforeById = $children === '' ? [] : array_column($before, null, 'id');
                foreach ($current as &$node) {
                    if ($children !== '') {
                        $next = $children === 'equipments' ? 'rubrics' : '';
                        $node[$children] = $merge($node[$children] ?? [], $beforeById[$node['id']][$children] ?? [], $next, ($node['deleted_at'] ?? null) ? $node['id'] : null);
                        if ($node['deleted_at'] ?? null) {
                            $cascade = function (array $rows) use (&$cascade, $node): array {
                                foreach ($rows as &$row) {
                                    $row['deleted_at'] ??= $node['deleted_at'];
                                    $row['deleted_by'] ??= $node['deleted_by'];
                                    foreach (['equipments', 'rubrics'] as $key) {
                                        if (isset($row[$key])) {
                                            $row[$key] = $cascade($row[$key]);
                                        }
                                    }
                                }

                                return $rows;
                            };
                            $node[$children] = $cascade($node[$children]);
                        }
                    }
                } unset($node);

                return $current;
            };
            $tree['sections'] = $merge($tree['sections'], $reference['sections'] ?? [], 'equipments');
        }

        $sections = self::withoutPurged($tree, array_fill_keys($revision->purged_element_ids ?? [], true))['sections'];
        if (count($sections) > 1) {
            $sections = array_values(DocumentSectionType::orderRows($sections, 'family', DocumentSectionType::options()));
        }

        return new DocumentContent($sections, metadata: $revision->metadata_snapshot);
    }

    public function reference(DocumentRevision $revision): array
    {
        $reference = $revision->base_revision_id !== null
            ? $this->clean($this->manifestTree(
                $revision->baseRevision->entries()->get()->toArray(),
                $revision->baseRevision->metadata_snapshot,
            ))
            : $this->manifestTree($revision->initial_reference ?? [], $revision->metadata_snapshot);

        return self::withoutPurged($reference, array_fill_keys($revision->purged_element_ids ?? [], true));
    }

    /** Le retrait s’applique à l’élément et à ses descendants dans cette révision. */
    public static function withoutPurged(array $tree, array $purged): array
    {
        if ($purged === []) {
            return $tree;
        }

        $list = array_is_list($tree);
        foreach ($tree as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? $row['data']['id'] ?? '';
            if (isset($purged[$id])) {
                unset($tree[$key]);
            } else {
                $tree[$key] = self::withoutPurged($row, $purged);
            }
        }

        return $list ? array_values($tree) : $tree;
    }

    /** Une référence est un manifeste léger de versions, sans copie des textes. */
    public function manifest(DocumentRevision $revision): array
    {
        return $revision->entries()->get()->map(fn ($row) => $row->only(['revision_id', 'element_id', 'element_version_id', 'parent_element_id', 'position', 'family_key', 'normalized_tag', 'rubric_origin_key']))->all();
    }

    private function manifestTree(array $manifest, array $metadata): array
    {
        $versions = $this->versions(array_column($manifest, 'element_version_id'));
        $definitions = $this->definitions($versions);
        $byParent = [];
        foreach ($manifest as $row) {
            $byParent[$row['parent_element_id'] ?? ''][] = $row;
        }
        $build = function (?string $parent) use (&$build, $byParent, $versions, $definitions): array {
            $rows = $byParent[$parent ?? ''] ?? [];
            usort($rows, fn ($a, $b) => $a['position'] <=> $b['position'] ?: strcmp($a['element_id'], $b['element_id']));
            $result = [];
            foreach ($rows as $row) {
                $version = $versions[$row['element_version_id']];
                $node = ['id' => $row['element_id'], ...$version->payload, 'deleted_at' => null, 'deleted_by' => null, 'deleted_individually' => false];
                if ($version->definition_version_id !== null) {
                    $node['definition'] = $definitions[$version->definition_version_id]->definition;
                }
                if (isset($node['family'])) {
                    $node['equipments'] = $build($node['id']);
                } elseif (isset($node['type'])) {
                    $node['rubrics'] = $build($node['id']);
                    foreach ($node['type']['rubrics'] ?? [] as $key => $configured) {
                        if (isset($configured['definition_version_id'])) {
                            $node['type']['rubrics'][$key] = $definitions[$configured['definition_version_id']]->definition;
                        }
                    }
                }
                $result[] = $node;
            }

            return $result;
        };

        return ['schema_version' => 1, 'metadata' => $metadata, 'sections' => $build(null)];
    }

    private function versions(array $ids): Collection
    {
        return $ids === [] ? collect() : DocumentElementVersion::whereKey(array_values(array_unique($ids)))->get()->keyBy('id');
    }

    /** Les rubriques et les types d’équipement partagent les mêmes définitions figées. */
    private function definitions(Collection $versions): Collection
    {
        $ids = $versions->pluck('definition_version_id')->filter()->all();
        foreach ($versions as $version) {
            foreach ($version->payload['type']['rubrics'] ?? [] as $definition) {
                if (isset($definition['definition_version_id'])) {
                    $ids[] = $definition['definition_version_id'];
                }
            }
        }

        return $ids === [] ? collect() : RubricDefinitionVersion::whereKey(array_values(array_unique($ids)))->get()->keyBy('id');
    }

    public function write(DocumentRevision $revision, array $tree, User $user, bool $journal = true, ?string $importedFile = null): void
    {
        $before = $revision->entries()->get()->keyBy('element_id');
        // Enfant d'abord : les clés étrangères empêchent les rattachements hors composition.
        DB::table('revision_elements')->where('revision_id', $revision->id)->whereNotNull('rubric_origin_key')->delete();
        DB::table('revision_elements')->where('revision_id', $revision->id)->whereNotNull('parent_element_id')->delete();
        DB::table('revision_elements')->where('revision_id', $revision->id)->delete();
        $entries = [];
        $definitions = [];
        $definitionVersion = function (string $source, array $definition) use (&$definitions, $user): RubricDefinitionVersion {
            $hash = $this->hash($definition);

            return $definitions[$source][$hash] ??= RubricDefinitionVersion::firstOrCreate(
                ['source_key' => $source, 'content_hash' => $hash],
                fn (): array => [
                    'rubric_id' => Rubric::find($source)?->id,
                    'version_number' => (RubricDefinitionVersion::where('source_key', $source)->max('version_number') ?? 0) + 1,
                    'definition' => $definition,
                    'created_by' => $user->id,
                ],
            );
        };
        $visit = function (array $nodes, string $kind, ?string $parent = null, string $section = '') use (&$visit, &$entries, $revision, $user, $definitionVersion): void {
            foreach ($nodes as $position => $node) {
                $element = DocumentElement::firstOrCreate(['id' => $node['id']], fn (): array => [
                    'functional_document_id' => $revision->functional_document_id,
                    'kind' => $kind,
                    'source_key' => $node['source_key'] ?? null,
                    'equipment_type_id' => $kind === 'equipment' ? Equipment::find($node['source_key'])?->id : null,
                    'rubric_id' => $kind === 'rubric' ? Rubric::find($node['source_key'])?->id : null,
                    'created_by' => $user->id,
                ]);
                if ($element->functional_document_id !== $revision->functional_document_id || $element->kind !== $kind) {
                    throw new \LogicException('Identité documentaire incompatible.');
                }
                if ($node['deleted_at'] ?? null) {
                    continue;
                }
                $definitionId = null;
                if ($kind === 'rubric') {
                    $definitionId = $definitionVersion((string) $node['source_key'], $node['definition'])->id;
                }
                $payload = array_diff_key($node, array_flip(['id', 'equipments', 'rubrics', 'definition', 'deleted_at', 'deleted_by', 'deleted_individually']));
                // Les rubriques sont figées séparément : le type ne recopie pas leurs définitions.
                if ($kind === 'equipment') {
                    $payload['type']['rubrics'] = array_map(fn (array $rubric): array => [
                        'id' => $rubric['id'],
                        'definition_version_id' => $definitionVersion((string) $rubric['id'], $rubric)->id,
                    ], $payload['type']['rubrics'] ?? []);
                }
                $payload = $this->compactStatus($payload);
                $hash = $this->hash(['payload' => $payload, 'definition' => $definitionId]);
                $version = DocumentElementVersion::firstOrCreate(['element_id' => $element->id, 'content_hash' => $hash], ['definition_version_id' => $definitionId, 'payload_schema_version' => 1, 'payload' => $payload, 'created_by' => $user->id]);
                $normalizedTag = $kind === 'equipment' ? EquipmentTag::key($section, $node['tag'] ?? null, $node['description'] ?? null) : null;
                $entry = ['revision_id' => $revision->id, 'functional_document_id' => $revision->functional_document_id, 'element_id' => $element->id, 'element_version_id' => $version->id, 'parent_element_id' => $parent, 'position' => $position, 'family_key' => $kind === 'section' ? $node['family'] : null, 'normalized_tag' => $normalizedTag, 'rubric_origin_key' => $kind === 'rubric' ? $node['source_key'] : null];
                DB::table('revision_elements')->insert($entry);
                $entries[$element->id] = $entry;
                if ($kind === 'section') {
                    $visit($node['equipments'], 'equipment', $element->id, $node['family']);
                } elseif ($kind === 'equipment') {
                    $visit($node['rubrics'], 'rubric', $element->id);
                }
            }
        };
        // L’ordre du catalogue est une préférence d’affichage, distincte du journal de la révision.
        $sections = $tree['sections'];
        usort($sections, fn (array $left, array $right): int => ($before[$left['id']]->position ?? PHP_INT_MAX) <=> ($before[$right['id']]->position ?? PHP_INT_MAX));
        $visit($sections, 'section');
        if (! $journal) {
            return;
        }
        $nodes = app(RevisionContent::class)->index($tree);
        $previouslyDeleted = $revision->changes()->where('operation', 'deleted')->pluck('element_id')->flip();
        foreach (array_unique([...$before->keys()->all(), ...array_keys($entries)]) as $id) {
            $old = $before[$id] ?? null;
            $new = $entries[$id] ?? null;
            if ($old && $new && $old->element_version_id === $new['element_version_id'] && $old->parent_element_id === $new['parent_element_id'] && $old->position === $new['position']) {
                continue;
            }
            $details = [
                'previous_parent' => $old?->parent_element_id, 'previous_position' => $old?->position,
                'parent' => $new['parent_element_id'] ?? null, 'position' => $new['position'] ?? null,
                'deleted_individually' => $nodes[$id]['deleted_individually'] ?? false,
            ];
            if ($importedFile !== null) {
                $details['word_import'] = $importedFile;
            }
            DocumentChange::create(['revision_id' => $revision->id, 'save_version' => $revision->save_version, 'element_id' => $id, 'operation' => $new === null ? 'deleted' : ($old === null ? (isset($previouslyDeleted[$id]) ? 'restored' : 'added') : ($old->element_version_id !== $new['element_version_id'] ? 'modified' : 'moved')), 'previous_version_id' => $old?->element_version_id, 'new_version_id' => $new['element_version_id'] ?? null, 'details' => $details, 'author_id' => $user->id]);
        }
    }

    /** État final transmis à la révision suivante, sans les suppressions précédentes. */
    public function clean(array $tree): array
    {
        $result = [];
        foreach ($tree as $key => $value) {
            if (in_array($key, ['deleted_at', 'deleted_by', 'deleted_individually'], true)) {
                continue;
            }
            if (is_array($value)) {
                if (($value['deleted_at'] ?? null) || ($value['data']['deleted_at'] ?? null)) {
                    continue;
                }
                $value = $this->clean($value);
                if (array_is_list($tree)) {
                    $result[] = $value;

                    continue;
                }
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /** Les marqueurs nuls ne doivent pas creer de nouvelles versions au clonage. */
    private function compactStatus(array $tree): array
    {
        foreach ($tree as $key => &$value) {
            if (in_array($key, ['deleted_at', 'deleted_by', 'deleted_individually'], true) && ! $value) {
                unset($tree[$key]);

                continue;
            }
            if (is_array($value)) {
                $value = $this->compactStatus($value);
            }
        } unset($value);

        return $tree;
    }

    public function hash(array $value): string
    {
        $sort = function (array $data) use (&$sort): array {
            if (! array_is_list($data)) {
                ksort($data);
            } foreach ($data as &$item) {
                if (is_array($item)) {
                    $item = $sort($item);
                }
            }

            return $data;
        };

        return hash('sha256', json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}

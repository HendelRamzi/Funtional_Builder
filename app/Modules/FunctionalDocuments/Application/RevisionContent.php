<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Application\ListGroupContent;
use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\RevisionElement;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Conversion et validation à la frontière entre formulaire et document sémantique. */
final class RevisionContent
{
    private array $owners = [];

    private array $parents = [];

    public function read(DocumentRevision $draft): DocumentContent
    {
        return app(RevisionStore::class)->read($draft);
    }

    /** Le schéma des éléments déjà enregistrés vient de leur snapshot, jamais du catalogue courant. */
    public function fromForm(DocumentRevision $draft, array $state, array $deleted, User $user, bool $complete = false, array $copies = []): DocumentContent
    {
        $state = NormalizeListInput::clean($state);
        Validator::make($state, [
            'sections' => ['present', 'array'], 'sections.*' => ['array'],
            'sections.*.type' => ['required', 'string'], 'sections.*.data' => ['required', 'array'],
            'sections.*.data.equipments' => ['sometimes', 'array'], 'sections.*.data.equipments.*' => ['array'],
            'sections.*.data.equipments.*.rubrics' => ['sometimes', 'array'],
        ])->validate();
        $ids = $this->incomingIds($state);
        $foreign = DocumentElement::whereIn('id', $ids)->where('functional_document_id', '!=', $draft->functional_document_id)->exists();
        if (! $foreign && $ids !== []) {
            $versions = DocumentElementVersion::whereIn(
                'element_id',
                DocumentElement::select('id')->where('functional_document_id', '!=', $draft->functional_document_id),
            );
            if ($versions->getModel()->getConnection()->getDriverName() === 'mysql') {
                $versions->whereRaw("JSON_OVERLAPS(JSON_EXTRACT(payload, '$**.id'), ?)", [json_encode($ids, JSON_THROW_ON_ERROR)]);
            } else {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $versions->whereRaw(
                    "EXISTS (SELECT 1 FROM json_tree(document_element_versions.payload) AS line WHERE line.key = 'id' AND line.value IN ($placeholders))",
                    $ids,
                );
            }
            $foreign = $versions->exists();
        }
        $this->ensure(! $foreign, 'Un identifiant appartient à un autre fonctionnel.');
        $this->owners = DocumentElement::whereIn('id', $ids)->get()->keyBy('id')->all();
        $oldTree = $this->read($draft)->toArray();
        $old = $this->index($oldTree);
        $this->parents = [];
        foreach ($oldTree['sections'] as $section) {
            foreach ($section['equipments'] as $equipment) {
                $this->parents[$equipment['id']] = $section['id'];
                foreach ($equipment['rubrics'] as $rubric) {
                    $this->parents[$rubric['id']] = $equipment['id'];
                }
            }
        }
        $configurations = app(GetEquipmentConfigurations::class);
        $catalogue = $configurations->all();
        $seen = [];
        $families = [];
        $tags = [];
        $sections = [];
        foreach ($state['sections'] ?? [] as $section) {
            $data = $section['data'] ?? [];
            $id = $this->identity($data, $draft, $seen, 'section');
            $family = $section['type'] ?? '';
            $this->ensure(array_key_exists($family, EquipmentFamily::options()), 'Famille inconnue.');
            $this->ensure(! isset($old[$id]) || $old[$id]['family'] === $family, 'La famille existante ne peut pas être remplacée.');
            $status = $this->deletion($id, $deleted, $old, $user);
            if (! $status['deleted_at']) {
                $this->ensure(! isset($families[$family]), 'Une seule section active par famille est autorisée.');
                $families[$family] = true;
            }
            $equipments = [];
            foreach ($data['equipments'] ?? [] as $item) {
                $equipmentId = $this->identity($item, $draft, $seen, 'equipment', 'section_id', $id);
                $source = (string) ($item['equipment_type_id'] ?? '');
                $copied = $old[$copies[$equipmentId] ?? ''] ?? null;
                $this->ensure($copied === null || isset($copied['type']), 'Origine de copie invalide.');
                $type = $old[$equipmentId]['type'] ?? $copied['type'] ?? $catalogue[$source] ?? null;
                $this->ensure($type !== null && $type['family'] === $family && (string) $type['id'] === $source, 'Type incompatible avec la section.');
                $equipmentStatus = $this->deletion($equipmentId, $deleted, $old, $user, (bool) $status['deleted_at']);
                $tag = trim((string) ($item['tag'] ?? ''));
                $description = (string) ($item['description'] ?? '');
                $this->ensure(mb_strlen($tag) <= 255 && mb_strlen($description) <= 20000, 'Tag ou description trop long.');
                if (! $equipmentStatus['deleted_at']) {
                    if ($complete) {
                        $this->ensure($tag !== '' && trim($description) !== '', 'Renseignez le tag et la description de chaque équipement.');
                    }
                    $normalized = mb_strtolower($tag);
                    $this->ensure($tag === '' || ! isset($tags[$normalized]), 'Ce tag est déjà utilisé.');
                    if ($tag !== '') {
                        $tags[$normalized] = true;
                    }
                }
                $rubrics = [];
                $origins = [];
                $snapshotRubrics = array_column($type['rubrics'], null, 'id');
                $availableType = $configurations->withNewRubrics($type, $catalogue[$source] ?? null);
                $allowed = array_column($availableType['rubrics'], null, 'id');
                $order = array_flip(array_keys($allowed));
                foreach ($item['rubrics'] ?? [] as $rubric) {
                    $values = $rubric['data'] ?? [];
                    $rubricId = $this->identity($values, $draft, $seen, 'rubric', 'equipment_id', $equipmentId);
                    $sourceRubric = (string) Str::after($rubric['type'] ?? '', 'rubric_');
                    $copiedRubric = $old[$copies[$rubricId] ?? ''] ?? null;
                    $this->ensure($copiedRubric === null || (isset($copiedRubric['definition']) && ($this->parents[$copiedRubric['id']] ?? null) === ($copies[$equipmentId] ?? null)), 'Origine de rubrique incompatible.');
                    $definition = $old[$rubricId]['definition'] ?? $copiedRubric['definition'] ?? $allowed[$sourceRubric] ?? null;
                    $this->ensure($definition !== null && (string) $definition['id'] === $sourceRubric, 'Rubrique non autorisée pour cet équipement.');
                    $rubricStatus = $this->deletion($rubricId, $deleted, $old, $user, (bool) $equipmentStatus['deleted_at']);
                    if (! $rubricStatus['deleted_at']) {
                        $this->ensure(! isset($origins[$sourceRubric]), 'Une seule occurrence active de la rubrique est autorisée.');
                        $origins[$sourceRubric] = true;
                    }
                    $content = $this->groups($values['content'] ?? [], $definition, $deleted, $old, $user, $seen, $complete && ! $rubricStatus['deleted_at'], (bool) $rubricStatus['deleted_at']);
                    $rubrics[] = ['id' => $rubricId, 'source_key' => $sourceRubric, 'definition' => $definition, 'content' => $content, ...$rubricStatus];
                }
                usort($rubrics, fn ($a, $b): int => ($order[$a['source_key']] ?? PHP_INT_MAX) <=> ($order[$b['source_key']] ?? PHP_INT_MAX));
                $type['rubrics'] = array_values($snapshotRubrics + array_intersect_key($allowed, $origins));
                $equipments[] = ['id' => $equipmentId, 'source_key' => $source, 'type' => $type, 'tag' => $tag ?: null, 'description' => $description ?: null, 'rubrics' => $rubrics, ...$equipmentStatus];
            }
            // L'ordre alphabétique reste déterministe, y compris en cas de tags provisoirement vides.
            usort($equipments, fn ($a, $b): int => strnatcasecmp($a['tag'] ?? '', $b['tag'] ?? '') ?: strcmp($a['id'], $b['id']));
            $sections[] = ['id' => $id, 'family' => $family, 'label' => $old[$id]['label'] ?? EquipmentFamily::options()[$family], 'equipments' => $equipments, ...$status];
        }
        if ($complete) {
            $this->ensure($families !== [], 'Ajoutez au moins une section active.');
        }
        if ($draft->hasComparisonReference()) {
            $reference = $this->index(app(RevisionStore::class)->reference($draft));
            foreach (array_keys(array_diff_key($old, $seen)) as $id) {
                $this->ensure(! isset($reference[$id]), 'Un élément initial absent doit être supprimé explicitement.');
            }
        }

        return new DocumentContent($sections, metadata: $this->metadata($draft));
    }

    private function metadata(DocumentRevision $draft): array
    {
        return $draft->metadata_snapshot ?? [];
    }

    private function identity(array $row, DocumentRevision $draft, array &$seen, ?string $model = null, ?string $parentColumn = null, ?string $parentId = null): string
    {
        $id = $row['_tracking_id'] ?? '';
        $this->ensure(is_string($id) && Str::isUuid($id) && ! isset($seen[$id]), 'Identifiant invalide ou réutilisé.');
        $seen[$id] = true;
        if ($model && ($existing = $this->owners[$id] ?? null)) {
            $entry = RevisionElement::where('revision_id', $draft->id)->where('element_id', $id)->first();
            $this->ensure($existing->functional_document_id === $draft->functional_document_id && $existing->kind === $model && ($parentColumn === null || ($entry->parent_element_id ?? $this->parents[$id] ?? $parentId) === $parentId), 'Cet élément appartient à un autre parent ou fonctionnel.');
        }

        return $id;
    }

    private function incomingIds(array $state): array
    {
        $ids = isset($state['_tracking_id']) && is_string($state['_tracking_id']) ? [$state['_tracking_id']] : [];
        foreach ($state as $value) {
            if (is_array($value)) {
                $ids = [...$ids, ...$this->incomingIds($value)];
            }
        }

        return $ids;
    }

    private function deletion(string $id, array $deleted, array $old, User $user, bool $parent = false): array
    {
        $own = isset($deleted[$id]);
        $date = $own || $parent ? ($old[$id]['deleted_at'] ?? now()->toIso8601String()) : null;

        return ['deleted_individually' => $own, 'deleted_at' => $date, 'deleted_by' => $date ? ($old[$id]['deleted_by'] ?? $user->id) : null];
    }

    /** Ne stocke que les valeurs reconnues par le format configuré. */
    private function groups(array $content, array $definition, array $deleted, array $old, User $user, array &$seen, bool $complete, bool $parentDeleted): array
    {
        $result = [];
        $keys = array_column($definition['groups'], 'key');
        $this->ensure(array_diff(array_keys($content), $keys) === [], 'Groupe de contenu inconnu.');
        foreach ($definition['groups'] as $group) {
            $blocks = array_values($content[$group['key']] ?? []);
            $this->ensure(count($blocks) <= 1 && (! $complete || ! $group['required'] || count($blocks) === 1), 'La structure du groupe doit être respectée.');
            foreach ($blocks as $block) {
                $this->ensure(($block['type'] ?? '') === $group['allowed_blocks'][0], 'Format de bloc non autorisé.');
                $data = $block['data'] ?? [];
                $id = $this->identity($data, new DocumentRevision, $seen);
                if ($block['type'] === 'paragraph') {
                    $values = ['text' => $this->text($data['text'] ?? null, $group['max_text_length'], $complete)];
                } elseif ($group['item_format'] === 'alarms') {
                    $unit = $this->text($data['unit'] ?? null, 30, $complete && ($group['required'] || ListGroupContent::hasContent([$block], $deleted)));
                    $alarms = [];
                    $codes = [];
                    foreach ($data['alarms'] ?? [] as $alarm) {
                        $alarmId = $this->identity($alarm, new DocumentRevision, $seen);
                        $status = $this->deletion($alarmId, $deleted, $old, $user);
                        $active = ! $parentDeleted && ! $status['deleted_at'];
                        $code = $alarm['code'] ?? null;
                        $value = $alarm['value'] ?? null;
                        $delay = ($alarm['delay_enabled'] ?? filled($alarm['delay'] ?? null)) ? ($alarm['delay'] ?? null) : null;
                        $this->ensure(! $active || $code === null || in_array($code, ['AH', 'AL', 'WH', 'WL'], true), 'Code d’alarme invalide.');
                        $this->ensure(! $active || $code === null || ! isset($codes[$code]), 'Code d’alarme dupliqué.');
                        if ($active && $code !== null) {
                            $codes[$code] = true;
                        }
                        $this->ensure(! $active || blank($value) || is_numeric($value), 'La valeur d’alarme doit être numérique.');
                        $this->ensure(! $active || blank($delay) || (is_numeric($delay) && $delay >= 1), 'Le retard doit être supérieur ou égal à 1 s.');
                        if ($complete && $active) {
                            $this->ensure(filled($code) && filled($value), 'Complétez les alarmes.');
                        }
                        $alarms[] = ['id' => $alarmId, 'code' => $code, 'value' => is_numeric($value) ? $value + 0 : null, 'delay' => is_numeric($delay) ? $delay + 0 : null, ...$status];
                    }
                    $this->ensure(count($codes) <= 4, 'Quatre alarmes actives au maximum.');
                    $this->ensure(! $complete || ! $group['required'] || $codes !== [], 'Ajoutez au moins une alarme active à la liste obligatoire.');
                    $values = ['unit' => $unit, 'alarms' => $alarms];
                } else {
                    $values = ['items' => $this->items($data['items'] ?? [], $group, $deleted, $old, $user, $seen, $complete, $parentDeleted)];
                }
                $result[$group['key']][] = ['type' => $block['type'], 'data' => ['id' => $id, ...$values]];
            }
        }

        return $result;
    }

    private function items(array $items, array $group, array $deleted, array $old, User $user, array &$seen, bool $complete, bool $parent, int $level = 1): array
    {
        $nested = $group['allowed_blocks'][0] === 'nested_list';
        $this->ensure($level <= ($nested ? min(6, $group['max_depth']) : 1), 'Profondeur de liste dépassée.');
        $result = [];
        $position = 0;
        foreach ($items as $item) {
            $id = $this->identity($item, new DocumentRevision, $seen);
            $status = $this->deletion($id, $deleted, $old, $user);
            $active = ! $parent && ! $status['deleted_at'];
            if ($active) {
                $position++;
            }
            $required = $complete && $active;
            if (in_array($group['item_format'], ['parameters', 'timers'], true)) {
                $value = ['code' => ! $active && isset($old[$id]['code']) ? $old[$id]['code'] : ($group['item_format'] === 'parameters' ? 'P' : 'T').str_pad((string) $position, 2, '0', STR_PAD_LEFT),
                    'value' => $this->text($item['value'] ?? null, $group['max_text_length'], $required),
                    'description' => $this->text($item['description'] ?? null, $group['max_text_length'], $required)];
            } else {
                $value = ['text' => $this->text($item['text'] ?? null, $group['max_text_length'], $required)];
                if ($nested) {
                    $value['show_bullet'] = (bool) ($item['show_bullet'] ?? true);
                }
            }
            $children = $item['children'] ?? [];
            if ($children !== []) {
                $value['children'] = $this->items($children, $group, $deleted, $old, $user, $seen, $complete, ! $active, $level + 1);
            }
            $result[] = ['id' => $id, ...$value, ...$status];
        }
        if ($complete && $group['required'] && ! $parent && $level === 1) {
            $this->ensure($position >= 1, 'Ajoutez au moins un élément actif à la liste.');
        }

        return $result;
    }

    private function text(mixed $value, int $limit, bool $required): ?string
    {
        $this->ensure($value === null || is_string($value), 'Valeur textuelle attendue.');
        $this->ensure(mb_strlen($value ?? '') <= $limit && (! $required || filled($value)), 'Texte manquant ou trop long.');

        return $value;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['document' => $message]);
        }
    }

    /** Index sémantique commun au journal et au futur export. */
    public function index(array $tree): array
    {
        $nodes = [];
        if (isset($tree['id']) && is_string($tree['id']) && Str::isUuid($tree['id'])) {
            $nodes[$tree['id']] = $tree;
        }
        foreach ($tree as $child) {
            if (is_array($child)) {
                $nodes += $this->index($child);
            }
        }

        return $nodes;
    }

    /** Adaptation d'interface uniquement : les UUID de tableaux ne sont jamais stockés. */
    public function formState(array $tree): array
    {
        $sections = [];
        foreach ($tree['sections'] ?? [] as $section) {
            $equipments = [];
            foreach ($section['equipments'] as $equipment) {
                $rubrics = [];
                foreach ($equipment['rubrics'] as $rubric) {
                    $rubrics[$rubric['id']] = ['type' => 'rubric_'.$rubric['source_key'], 'data' => [
                        '_tracking_id' => $rubric['id'], 'rubric_id' => $rubric['source_key'], 'content' => $this->interfaceValues($rubric['content']),
                    ]];
                }
                $equipments[$equipment['id']] = ['_tracking_id' => $equipment['id'], 'equipment_type_id' => $equipment['source_key'], 'tag' => $equipment['tag'], 'description' => $equipment['description'], 'rubrics' => $rubrics];
            }
            $sections[$section['id']] = ['type' => $section['family'], 'data' => ['_tracking_id' => $section['id'], 'equipments' => $equipments]];
        }

        return ['sections' => $sections];
    }

    private function interfaceValues(array $tree): array
    {
        $result = [];
        foreach ($tree as $key => $value) {
            if (in_array($key, ['deleted_at', 'deleted_by', 'deleted_individually'], true)) {
                continue;
            }
            $result[$key === 'id' ? '_tracking_id' : $key] = is_array($value) ? $this->interfaceValues($value) : $value;
        }

        return $result;
    }
}

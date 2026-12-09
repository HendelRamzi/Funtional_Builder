<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reprise historique figee : aucune dependance aux modeles applicatifs. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('legacy_document_drafts')->lazyById() as $draft) {
                $document = DB::table('functional_documents')->find($draft->functional_document_id);
                $project = DB::table('projects')->find($document->project_id);
                $metadata = ['document_id' => $document->id, 'title' => $document->title, 'project' => ['id' => $project->id, 'name' => $project->name, 'code' => $project->code]];
                $revision = DB::table('document_revisions')->insertGetId(['functional_document_id' => $document->id, 'numbering_scheme' => 'alphabetic', 'sequence_number' => 0, 'status' => 'draft', 'save_version' => $draft->version, 'metadata_snapshot' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_by' => $document->created_by, 'created_at' => $draft->created_at, 'updated_at' => $draft->updated_at]);
                $reference = json_decode($draft->reference_content ?? 'null', true);
                if ($reference !== null) {
                    $this->write($revision, $document->id, $reference['sections'] ?? [], $document->created_by);
                    $manifest = DB::table('revision_elements')->where('revision_id', $revision)->get()->map(fn ($row) => (array) $row)->all();
                    DB::table('document_revisions')->where('id', $revision)->update(['initial_reference' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
                    $this->clear($revision);
                }
                $sections = [];
                foreach (DB::table('legacy_document_sections')->where('draft_id', $draft->id)->orderBy('position')->get() as $section) {
                    $equipments = [];
                    foreach (DB::table('legacy_document_equipments')->where('section_id', $section->id)->orderBy('position')->get() as $equipment) {
                        $rubrics = [];
                        foreach (DB::table('legacy_document_rubrics')->where('equipment_id', $equipment->id)->orderBy('position')->get() as $rubric) {
                            $rubrics[] = ['id' => $rubric->id, 'source_key' => $rubric->source_rubric_key, 'definition' => json_decode($rubric->definition_snapshot, true), 'content' => json_decode($rubric->content, true), 'deleted_at' => $rubric->deleted_at, 'deleted_by' => $rubric->deleted_by, 'deleted_individually' => (bool) $rubric->deleted_individually];
                        }
                        $equipments[] = ['id' => $equipment->id, 'source_key' => $equipment->source_type_key, 'type' => json_decode($equipment->type_snapshot, true), 'tag' => $equipment->tag, 'description' => $equipment->description, 'rubrics' => $rubrics, 'deleted_at' => $equipment->deleted_at, 'deleted_by' => $equipment->deleted_by, 'deleted_individually' => (bool) $equipment->deleted_individually];
                    }
                    $sections[] = ['id' => $section->id, 'family' => $section->family_code, 'label' => $section->label, 'equipments' => $equipments, 'deleted_at' => $section->deleted_at, 'deleted_by' => $section->deleted_by, 'deleted_individually' => (bool) $section->deleted_individually];
                }
                $this->write($revision, $document->id, $sections, $document->created_by);
                foreach (DB::table('legacy_document_comment_threads')->where('draft_id', $draft->id)->get() as $thread) {
                    $target = $thread->rubric_id ?? $thread->equipment_id;
                    DB::table('document_comment_threads')->insert(['id' => $thread->id, 'revision_id' => $revision, 'functional_document_id' => $document->id, 'element_id' => $target, 'context_version_id' => DB::table('revision_elements')->where('revision_id', $revision)->where('element_id', $target)->value('element_version_id'), 'created_by' => $thread->created_by, 'resolved_by' => $thread->resolved_by, 'resolved_at' => $thread->resolved_at, 'deleted_at' => $thread->deleted_at, 'created_at' => $thread->created_at, 'updated_at' => $thread->updated_at]);
                    foreach (DB::table('legacy_document_comment_messages')->where('thread_id', $thread->id)->get() as $message) {
                        DB::table('document_comment_messages')->insert((array) $message);
                    }
                }
                foreach (DB::table('legacy_document_changes')->where('draft_id', $draft->id)->orderBy('id')->get() as $change) {
                    $element = DB::table('document_elements')->where('id', $change->element_id)->first();
                    if (! $element) {
                        foreach ($sections as $section) {
                            foreach ($section['equipments'] as $equipment) {
                                foreach ($equipment['rubrics'] as $rubric) {
                                    if (str_contains(json_encode($rubric), $change->element_id)) {
                                        $element = DB::table('document_elements')->find($rubric['id']);
                                        break 3;
                                    }
                                }
                            }
                        }
                    }
                    if ($element) {
                        DB::table('document_changes')->insert(['revision_id' => $revision, 'save_version' => $change->version, 'element_id' => $element->id, 'operation' => $change->operation, 'details' => json_encode(['legacy_element_id' => $change->element_id, 'before' => json_decode($change->before ?? 'null', true), 'after' => json_decode($change->after ?? 'null', true)]), 'author_id' => $change->author_id, 'created_at' => $change->created_at, 'updated_at' => $change->updated_at]);
                    }
                }
            }
        });
    }

    private function clear(int $revision): void
    {
        DB::table('revision_elements')->where('revision_id', $revision)->whereNotNull('rubric_origin_key')->delete();
        DB::table('revision_elements')->where('revision_id', $revision)->whereNotNull('parent_element_id')->delete();
        DB::table('revision_elements')->where('revision_id', $revision)->delete();
    }

    private function definition(array $definition, int $author): string
    {
        $source = (string) $definition['id'];
        $hash = $this->hash($definition);
        $found = DB::table('rubric_definition_versions')->where('source_key', $source)->where('content_hash', $hash)->value('id');
        if ($found) {
            return $found;
        }
        $id = (string) Str::uuid();
        DB::table('rubric_definition_versions')->insert(['id' => $id, 'rubric_id' => DB::table('rubrics')->where('id', $source)->value('id'), 'source_key' => $source, 'version_number' => (DB::table('rubric_definition_versions')->where('source_key', $source)->max('version_number') ?? 0) + 1, 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'content_hash' => $hash, 'created_by' => $author, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function write(int $revision, int $document, array $nodes, int $author, string $kind = 'section', ?string $parent = null, bool $parentDeleted = false): void
    {
        foreach ($nodes as $position => $node) {
            $deleted = $parentDeleted || filled($node['deleted_at'] ?? null);
            DB::table('document_elements')->insertOrIgnore(['id' => $node['id'], 'functional_document_id' => $document, 'kind' => $kind, 'source_key' => $node['source_key'] ?? null, 'equipment_type_id' => $kind === 'equipment' ? DB::table('equipments')->where('id', $node['source_key'])->value('id') : null, 'rubric_id' => $kind === 'rubric' ? DB::table('rubrics')->where('id', $node['source_key'])->value('id') : null, 'created_by' => $author, 'created_at' => now(), 'updated_at' => now()]);
            $definitionId = $kind === 'rubric' ? $this->definition($node['definition'], $author) : null;
            $payload = array_diff_key($node, array_flip(['id', 'equipments', 'rubrics', 'definition', 'deleted_at', 'deleted_by', 'deleted_individually']));
            if ($kind === 'equipment') {
                $payload['type']['rubrics'] = array_map(fn ($definition) => ['id' => $definition['id'], 'definition_version_id' => $this->definition($definition, $author)], $payload['type']['rubrics'] ?? []);
            }
            $payload = $this->compactStatus($payload);
            $hash = $this->hash(['payload' => $payload, 'definition' => $definitionId]);
            $version = DB::table('document_element_versions')->where('element_id', $node['id'])->where('content_hash', $hash)->value('id');
            if (! $version) {
                $version = (string) Str::uuid();
                DB::table('document_element_versions')->insert(['id' => $version, 'element_id' => $node['id'], 'definition_version_id' => $definitionId, 'payload_schema_version' => 1, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'content_hash' => $hash, 'created_by' => $author, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! $deleted) {
                DB::table('revision_elements')->insert(['revision_id' => $revision, 'functional_document_id' => $document, 'element_id' => $node['id'], 'element_version_id' => $version, 'parent_element_id' => $parent, 'position' => $position, 'family_key' => $kind === 'section' ? $node['family'] : null, 'normalized_tag' => $kind === 'equipment' && filled($node['tag']) ? mb_strtolower(trim($node['tag'])) : null, 'rubric_origin_key' => $kind === 'rubric' ? $node['source_key'] : null]);
            } else {
                DB::table('document_changes')->insert(['revision_id' => $revision, 'save_version' => 0, 'element_id' => $node['id'], 'operation' => 'deleted', 'previous_version_id' => $version, 'details' => json_encode(['deleted_individually' => $node['deleted_individually'] ?? false]), 'author_id' => $node['deleted_by'] ?? $author, 'created_at' => $node['deleted_at'] ?? now(), 'updated_at' => now()]);
            }
            if ($kind === 'section') {
                $this->write($revision, $document, $node['equipments'], $author, 'equipment', $node['id'], $deleted);
            }
            if ($kind === 'equipment') {
                $this->write($revision, $document, $node['rubrics'], $author, 'rubric', $node['id'], $deleted);
            }
        }
    }

    private function compactStatus(array $tree): array
    {
        foreach ($tree as $key => &$value) {
            if (in_array($key, ['deleted_at', 'deleted_by', 'deleted_individually'], true) && ! $value) {
                unset($tree[$key]);

                continue;
            } if (is_array($value)) {
                $value = $this->compactStatus($value);
            }
        } unset($value);

        return $tree;
    }

    private function hash(array $value): string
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

    public function down(): void
    {
        throw new RuntimeException('Reprise de donnees : restaurer la sauvegarde complete pour revenir au schema precedent.');
    }
};

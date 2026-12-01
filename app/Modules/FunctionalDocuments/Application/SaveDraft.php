<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sauvegarde atomique du graphe et du journal, avec contrôle du bail et de la version. */
final class SaveDraft
{
    public function __construct(private DraftContent $content, private DraftLock $lock) {}

    public function handle(DocumentDraft $draft, User $user, string $token, int $version, array $state, array $deleted): DocumentDraft
    {
        return DB::transaction(function () use ($draft, $user, $token, $version, $state, $deleted): DocumentDraft {
            // Première écriture conditionnelle : protège aussi SQLite, sans SELECT FOR UPDATE effectif.
            $claimed = DocumentDraft::whereKey($draft->id)->where('version', $version)
                ->where('lock_owner_id', $user->id)->where('lock_token', $token)->where('lock_expires_at', '>', now())
                ->update(['version' => $version + 1]);
            $draft = DocumentDraft::findOrFail($draft->id);
            if ($claimed !== 1) {
                $this->lock->assertOwned($draft, $user, $token, $version);
                throw ValidationException::withMessages(['document' => 'Impossible de prendre la version à enregistrer. Votre saisie est conservée.']);
            }
            $before = $this->content->read($draft)->toArray();
            $tree = $this->content->fromForm($draft, $state, $deleted, $user)->toArray();
            // Libère les index actifs avant d'appliquer remplacements, restaurations et déplacements.
            foreach ([DocumentRubric::class, DocumentEquipment::class, DocumentSection::class] as $model) {
                $model::withTrashed()->where('draft_id', $draft->id)->update(['deleted_at' => now(), 'deleted_by' => $user->id, 'deleted_individually' => true]);
            }
            foreach ($tree['sections'] as $position => $section) {
                $status = $this->status($section);
                DocumentSection::withTrashed()->updateOrCreate(['id' => $section['id']], [
                    'draft_id' => $draft->id, 'family_code' => $section['family'], 'label' => $section['label'], 'position' => $position, ...$status,
                ]);
                foreach ($section['equipments'] as $equipmentPosition => $equipment) {
                    $typeId = Equipment::find($equipment['source_key'])?->id;
                    DocumentEquipment::withTrashed()->updateOrCreate(['id' => $equipment['id']], [
                        'draft_id' => $draft->id, 'section_id' => $section['id'], 'equipment_type_id' => $typeId,
                        'source_type_key' => $equipment['source_key'], 'type_snapshot' => $equipment['type'],
                        'tag' => $equipment['tag'], 'normalized_tag' => filled($equipment['tag']) ? mb_strtolower(trim($equipment['tag'])) : null,
                        'description' => $equipment['description'], 'position' => $equipmentPosition, ...$this->status($equipment),
                    ]);
                    foreach ($equipment['rubrics'] as $rubricPosition => $rubric) {
                        $rubricId = Rubric::find($rubric['source_key'])?->id;
                        DocumentRubric::withTrashed()->updateOrCreate(['id' => $rubric['id']], [
                            'draft_id' => $draft->id, 'equipment_id' => $equipment['id'], 'rubric_id' => $rubricId,
                            'source_rubric_key' => $rubric['source_key'], 'position' => $rubricPosition,
                            'definition_snapshot' => $rubric['definition'], 'content' => $rubric['content'], ...$this->status($rubric),
                        ]);
                    }
                }
            }
            $version++;
            $oldNodes = $this->content->index($before);
            $newNodes = $this->content->index($tree);
            foreach (array_unique([...array_keys($oldNodes), ...array_keys($newNodes)]) as $id) {
                $old = $this->line($oldNodes[$id] ?? null);
                $new = $this->line($newNodes[$id] ?? null);
                if ($old === $new) {
                    continue;
                }
                $operation = $old === null ? 'added' : ($new === null || ($new['deleted_at'] ?? null) ? 'deleted' : (($old['deleted_at'] ?? null) ? 'restored' : 'modified'));
                DocumentChange::create(['draft_id' => $draft->id, 'version' => $version, 'element_id' => $id, 'operation' => $operation, 'before' => $old, 'after' => $new, 'author_id' => $user->id]);
            }
            $draft->version = $version;
            if ($draft->reference_initialized_at === null) {
                $draft->reference_content = $tree;
                $draft->reference_initialized_at = now();
            }
            $draft->save();
            $draft->document->update(['updated_by' => $user->id]);

            return $draft->fresh();
        });
    }

    private function status(array $node): array
    {
        return array_intersect_key($node, array_flip(['deleted_at', 'deleted_by', 'deleted_individually']));
    }

    /** Les descendants ont leurs propres événements ; le parent ne duplique pas tout leur contenu. */
    private function line(?array $node): ?array
    {
        if ($node === null) {
            return null;
        }
        $line = array_diff_key($node, array_flip(['sections', 'equipments', 'rubrics', 'content', 'children', 'items', 'alarms']));
        foreach (['equipments', 'rubrics', 'children', 'items', 'alarms'] as $collection) {
            if (isset($node[$collection])) {
                $line[$collection.'_order'] = array_column($node[$collection], 'id');
            }
        }

        return $line;
    }
}

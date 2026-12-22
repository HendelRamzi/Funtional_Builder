<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Sauvegarde atomique sans bail d'edition. */
final class SaveRevision
{
    public function __construct(private RevisionContent $content, private RevisionStore $store) {}

    public function handle(DocumentRevision $revision, User $user, int $version, array $state, array $deleted, array $copies = [], ?RevisionValidationReport $report = null, ?string $importedFile = null): DocumentRevision
    {
        Gate::forUser($user)->authorize('update', $revision->fresh());

        return DB::transaction(function () use ($revision, $user, $version, $state, $deleted, $copies, $report, $importedFile): DocumentRevision {
            $changed = DocumentRevision::whereKey($revision->id)->where('status', 'draft')->where('save_version', $version)->update(['save_version' => $version + 1]);
            if ($changed !== 1) {
                throw ValidationException::withMessages(['document' => __('Cette revision a change ou est en lecture seule. Votre saisie est conservee.')]);
            }
            $revision = $revision->fresh();
            $old = $this->content->index($this->store->read($revision)->toArray());
            $requested = RevisionContent::requestedPurges($deleted);
            $purged = array_fill_keys($revision->purged_element_ids ?? [], true) + $requested;
            $tree = $this->content->fromForm($revision, $state, $deleted, $user, copies: $copies, report: $report)->toArray();
            $tree = RevisionStore::withoutPurged($tree, $purged);
            if ($requested !== []) {
                $revision->purged_element_ids = array_keys($purged);
            }
            foreach ($this->content->index($tree) as $id => $node) {
                if (($node['deleted_at'] ?? null) && ($old[$id]['deleted_at'] ?? null)) {
                    foreach (['text', 'value', 'description', 'show_bullet', 'delay', 'condition', 'display_name', 'tag', 'code', 'unit'] as $field) {
                        if (($node[$field] ?? null) !== ($old[$id][$field] ?? null)) {
                            throw ValidationException::withMessages(['document' => __('Restaurez cet élément avant de le modifier.')]);
                        }
                    }
                }
            }
            $this->store->write($revision, $tree, $user, importedFile: $importedFile);
            if ($revision->base_revision_id === null && $revision->initial_reference === null) {
                $revision->initial_reference = $this->store->manifest($revision);
            }
            $revision->save();
            $revision->document->update(['updated_by' => $user->id]);

            return $revision->fresh();
        });
    }
}

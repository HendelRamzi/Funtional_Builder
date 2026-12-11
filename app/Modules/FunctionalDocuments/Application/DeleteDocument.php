<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Suppression définitive ordonnée, sans toucher aux versions encore utilisées. */
final class DeleteDocument
{
    public function handle(FunctionalDocument|DocumentRevision $record, User $actor): bool
    {
        return DB::transaction(function () use ($record, $actor): bool {
            $record = $record->newQuery()->whereKey($record->getKey())->firstOrFail();
            Gate::forUser($actor)->authorize('delete', $record);
            $document = $record instanceof FunctionalDocument ? $record : $record->document;
            $revisions = $record instanceof FunctionalDocument ? $document->revisions()->get() : collect([$record]);
            $ids = $revisions->pluck('id')->all();

            if ($record instanceof DocumentRevision) {
                // Les révisions suivantes gardent leur comparaison même sans la révision source.
                $manifest = app(RevisionStore::class)->manifest($record);
                foreach ($document->revisions()->where('base_revision_id', $record->id)->get() as $dependent) {
                    $dependent->update(['base_revision_id' => null, 'initial_reference' => $manifest]);
                }
                if ($document->current_published_revision_id === $record->id) {
                    $replacement = $document->revisions()->whereNotIn('id', $ids)->where('status', 'published')->orderByDesc('id')->value('id');
                    $document->update(['current_published_revision_id' => $replacement, 'updated_by' => $actor->id]);
                }
            } else {
                $document->update(['current_published_revision_id' => null]);
                $document->revisions()->update(['base_revision_id' => null]);
            }

            $this->removeRevisions($ids);
            $this->pruneContent($document);
            if ($record instanceof FunctionalDocument) {
                $document->engineers()->detach();
                $document->delete();
            }

            return true;
        });
    }

    /** @param list<int> $ids */
    private function removeRevisions(array $ids): void
    {
        $requests = DB::table('requests')->where('subject_type', 'document_revision')->whereIn('subject_id', array_map('strval', $ids));
        foreach ((clone $requests)->pluck('id') as $requestId) {
            // Retirer uniquement les notifications dont une action pointe vers cette requête.
            foreach (DB::table('notifications')->where('data', 'like', '%'.$requestId.'%')->get() as $notification) {
                $data = json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR);
                foreach ($data['actions'] ?? [] as $action) {
                    $path = parse_url($action['url'] ?? '', PHP_URL_PATH) ?: '';
                    if (str_ends_with(rtrim($path, '/'), '/'.$requestId)) {
                        DB::table('notifications')->where('id', $notification->id)->delete();
                        break;
                    }
                }
            }
        }
        DB::table('request_events')->whereIn('request_id', (clone $requests)->select('id'))->delete();
        $requests->delete();
        $threads = DB::table('document_comment_threads')->whereIn('revision_id', $ids)->select('id');
        // Le query builder inclut aussi les commentaires déjà masqués par leur soft delete.
        DB::table('document_comment_messages')->whereIn('thread_id', $threads)->delete();
        DB::table('document_comment_threads')->whereIn('revision_id', $ids)->delete();
        DB::table('document_changes')->whereIn('revision_id', $ids)->delete();
        foreach (DB::table('document_exports')->whereIn('revision_id', $ids)->get() as $export) {
            DB::afterCommit(function () use ($export): void {
                if (! DB::table('document_exports')->where('storage_disk', $export->storage_disk)->where('path', $export->path)->exists()) {
                    Storage::disk($export->storage_disk)->delete($export->path);
                }
            });
        }
        DB::table('document_exports')->whereIn('revision_id', $ids)->delete();
        // Détacher les parents évite les restrictions auto-référentes, notamment sous MySQL.
        DB::table('revision_elements')->whereIn('revision_id', $ids)->update(['parent_element_id' => null]);
        DB::table('revision_elements')->whereIn('revision_id', $ids)->delete();
        DocumentRevision::whereIn('id', $ids)->delete();
    }

    private function pruneContent(FunctionalDocument $document): void
    {
        $elements = DB::table('document_elements')->where('functional_document_id', $document->id)->select('id');
        $versions = DB::table('document_element_versions')->whereIn('element_id', $elements);
        $used = DB::table('revision_elements')->where('functional_document_id', $document->id)->pluck('element_version_id')->all();
        foreach ($document->revisions()->get() as $revision) {
            $used = [...$used, ...array_column($revision->initial_reference ?? [], 'element_version_id')];
            foreach ($revision->changes()->get() as $change) {
                $used[] = $change->previous_version_id;
                $used[] = $change->new_version_id;
            }
        }
        $used = [...$used, ...DB::table('document_comment_threads')->where('functional_document_id', $document->id)->pluck('context_version_id')->all()];
        // Les versions immuables sont purgées uniquement après vérification de toutes leurs références.
        $unused = (clone $versions)->whereNotIn('id', array_values(array_filter(array_unique($used))));
        $definitions = [];
        foreach ((clone $unused)->get() as $version) {
            $definitions[] = $version->definition_version_id;
            $payload = json_decode($version->payload, true, flags: JSON_THROW_ON_ERROR);
            $definitions = [...$definitions, ...array_column($payload['type']['rubrics'] ?? [], 'definition_version_id')];
        }
        $unused->delete();
        DB::table('document_elements')->where('functional_document_id', $document->id)
            ->whereNotIn('id', DB::table('document_element_versions')->select('element_id'))
            ->whereNotIn('id', DB::table('document_comment_threads')->select('element_id'))
            ->whereNotIn('id', DB::table('document_changes')->select('element_id'))->delete();
        if ($definitions !== []) {
            $retained = DB::table('document_element_versions')->whereNotNull('definition_version_id')->pluck('definition_version_id')->all();
            foreach (DB::table('document_element_versions')->whereNotNull('payload->type')->select('payload')->cursor() as $version) {
                $payload = json_decode($version->payload, true, flags: JSON_THROW_ON_ERROR);
                $retained = [...$retained, ...array_column($payload['type']['rubrics'] ?? [], 'definition_version_id')];
            }
            DB::table('rubric_definition_versions')->whereIn('id', array_values(array_filter(array_unique($definitions))))
                ->whereNotIn('id', array_values(array_unique($retained)))->delete();
        }
    }
}

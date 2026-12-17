<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Requests\Infrastructure\Eloquent\RequestEvent;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Publications et nouvelles revisions partagent leurs contenus immuables. */
final class RevisionWorkflow
{
    public const int PUBLICATION_COMMENT_MAX_LENGTH = 5000;

    public function start(FunctionalDocument $document, User $actor): DocumentRevision
    {
        Gate::forUser($actor)->authorize('startRevision', $document->fresh());

        return DB::transaction(function () use ($document, $actor): DocumentRevision {
            $document = FunctionalDocument::query()->lockForUpdate()->findOrFail($document->id);
            $this->ensure(! $document->draft()->exists(), __('Une revision est deja en cours.'));
            // Après suppression de toutes les révisions, le fonctionnel peut repartir à vide.
            if (! $document->revisions()->exists()) {
                $project = $document->project;

                return $document->revisions()->create([
                    'numbering_scheme' => $project->lifecycle === 'production' ? 'numeric' : 'alphabetic',
                    'sequence_number' => 0, 'status' => 'draft', 'created_by' => $actor->id,
                    'metadata_snapshot' => ['document_id' => $document->id, 'title' => $document->title, 'project' => ['id' => $project->id, 'name' => $project->name, 'code' => $project->code]],
                ]);
            }
            $base = $document->currentPublishedRevision;
            $this->ensure($base !== null, __('Publiez la premiere revision avant de continuer.'));
            $scheme = $document->project->lifecycle === 'production' ? 'numeric' : 'alphabetic';
            $number = ($document->revisions()->where('numbering_scheme', $scheme)->max('sequence_number') ?? -1) + 1;

            return $this->copy($base, $actor, $scheme, $number);
        });
    }

    public function copy(DocumentRevision $base, User $actor, string $scheme, int $number): DocumentRevision
    {
        Gate::forUser($actor)->authorize('startRevision', $base->document);
        $this->ensure($base->fresh()->status === 'published', __('La référence doit être publiée.'));
        $revision = DocumentRevision::create(['functional_document_id' => $base->functional_document_id, 'base_revision_id' => $base->id, 'numbering_scheme' => $scheme, 'sequence_number' => $number, 'status' => 'draft', 'metadata_snapshot' => $base->metadata_snapshot, 'created_by' => $actor->id]);
        $store = app(RevisionStore::class);
        $store->write($revision, $store->clean($store->read($base, false)->toArray()), $actor, false);

        return $revision;
    }

    public function publish(DocumentRevision $revision, User $actor, bool $fromRequest = false, bool $productionTransition = false, ?string $publicationComment = null): DocumentRevision
    {
        return DB::transaction(function () use ($revision, $actor, $fromRequest, $productionTransition, $publicationComment): DocumentRevision {
            $revision = $revision->fresh();
            $document = $revision->document;
            if ($productionTransition) {
                Gate::forUser($actor)->authorize('startProduction', $document->project);
            } else {
                Gate::forUser($actor)->authorize($fromRequest ? 'reviewPublication' : 'publishDevelopment', $revision);
            }
            $this->ensure($revision->status === ($fromRequest ? 'submitted' : 'draft'), __('Cette revision ne peut plus etre publiee.'));
            $this->ensure($productionTransition || $fromRequest || $document->project->lifecycle !== 'production', __('Envoyez une demande de publication pour ce projet.'));
            // Les mises en production automatiques et les demandes antérieures peuvent ne pas avoir de motif.
            $comment = $fromRequest || $productionTransition
                ? (filled($publicationComment) ? trim($publicationComment) : null)
                : $this->requirePublicationComment($publicationComment);

            $this->ensure(DocumentRevision::whereKey($revision->id)->where('status', $revision->status)->where('save_version', $revision->save_version)->update([
                'status' => 'published',
                'published_by' => $actor->id,
                'published_at' => now(),
                'publication_comment' => $comment,
            ]) === 1, 'La revision a change.');
            $document->update(['current_published_revision_id' => $revision->id]);

            return $revision->fresh();
        });
    }

    public function submit(DocumentRevision $revision, User $actor, ?string $message = null): WorkflowRequest
    {
        return DB::transaction(function () use ($revision, $actor, $message): WorkflowRequest {
            $revision = $revision->fresh();
            Gate::forUser($actor)->authorize('requestPublication', $revision);
            $this->ensure($revision->document->project->manager?->is_active && $revision->document->project->manager->hasRole(ApplicationRole::ProjectManager->value), __('Affectez un chef de projet actif avant l’envoi.'));
            $this->ensure($revision->document->project->lifecycle === 'production', __('Les demandes concernent les revisions en production.'));
            $message = $this->requirePublicationComment($message);
            $this->ensure(DocumentRevision::whereKey($revision->id)->where('status', 'draft')->where('save_version', $revision->save_version)->update(['status' => 'submitted']) === 1, __('La revision est en lecture seule.'));
            $request = WorkflowRequest::create(['type' => 'revision.publish', 'subject_type' => 'document_revision', 'subject_id' => (string) $revision->id, 'requester_id' => $actor->id, 'assignee_id' => $revision->document->project->project_manager_id, 'status' => 'pending', 'submitted_at' => now(), 'message' => $message, 'payload' => ['save_version' => $revision->save_version, 'type_label' => 'Publication de révision', 'subject_label' => $revision->document->title.' — Révision '.$revision->label]]);
            RequestEvent::create(['request_id' => $request->id, 'event' => 'submitted', 'new_status' => 'pending', 'actor_id' => $actor->id, 'comment' => $message]);
            if ($request->assignee_id) {
                $recipient = User::find($request->assignee_id);
                DB::afterCommit(fn () => Notification::make()->title('Publication demandée : '.$revision->document->title)->body('Révision '.$revision->label)->actions([Action::make('review')->label(__('Examiner'))->url(WorkflowRequestResource::getUrl('view', ['record' => $request]))])->sendToDatabase($recipient));
            }

            return $request;
        });
    }

    private function requirePublicationComment(?string $comment): string
    {
        return Validator::make(
            ['publication_comment' => trim($comment ?? '')],
            ['publication_comment' => ['required', 'string', 'max:'.self::PUBLICATION_COMMENT_MAX_LENGTH]],
            attributes: ['publication_comment' => 'motif de publication'],
        )->validate()['publication_comment'];
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['document' => __($message)]);
        }
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\Requests\Domain\RequestHandler;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Validation\ValidationException;

/** Adaptateur de publication fourni au module Requests. */
final class PublishRevisionRequest implements RequestHandler
{
    private function revision(WorkflowRequest $request): DocumentRevision
    {
        abort_unless($request->subject_type === 'document_revision', 422);

        return DocumentRevision::findOrFail($request->subject_id);
    }

    public function approve(WorkflowRequest $request, User $actor): void
    {
        $revision = $this->revision($request);
        if ($revision->save_version !== ($request->payload['save_version'] ?? null)) {
            throw ValidationException::withMessages(['request' => __('La version soumise a change.')]);
        }
        app(RevisionWorkflow::class)->publish($revision, $actor, fromRequest: true, publicationComment: $request->message);
    }

    public function revert(WorkflowRequest $request, User $actor): void
    {
        abort_unless($actor->can('reject', $request) || $actor->can('cancel', $request), 403);
        if (DocumentRevision::whereKey($this->revision($request)->id)->where('status', 'submitted')->update(['status' => 'draft']) !== 1) {
            throw ValidationException::withMessages(['request' => __('La revision ne peut pas redevenir editable.')]);
        }
    }

    public function review(WorkflowRequest $request): array
    {
        $revision = $this->revision($request);
        $store = app(RevisionStore::class);
        $current = $store->read($revision);
        $before = $store->reference($revision);

        return ['heading' => 'Demande de publication', 'approval_label' => 'Publier la révision', 'title' => $revision->document->title, 'subtitle' => 'Révision '.$revision->label, 'changes' => app(RevisionReview::class)->compare($current->toArray(), $before)];
    }
}

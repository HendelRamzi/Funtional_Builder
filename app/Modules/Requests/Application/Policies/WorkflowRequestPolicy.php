<?php

namespace App\Modules\Requests\Application\Policies;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;

/** Les decisions documentaires respectent le chef actuellement affecte au projet. */
class WorkflowRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('requests.view');
    }

    public function view(User $user, WorkflowRequest $request): bool
    {
        return app(AccessScope::class)->requests(WorkflowRequest::query()->whereKey($request->id), $user)->exists();
    }

    public function approve(User $user, WorkflowRequest $request): bool
    {
        if (! $user->can('requests.decide') || ! $this->view($user, $request)) {
            return false;
        }
        if ($request->type === 'revision.publish') {
            if ($request->subject_type !== 'document_revision') {
                return false;
            }
            $revision = DocumentRevision::find($request->subject_id);

            return $revision !== null && $user->can('reviewPublication', $revision);
        }

        return $request->assignee_id === $user->id;
    }

    public function reject(User $user, WorkflowRequest $request): bool
    {
        return $this->approve($user, $request);
    }

    public function cancel(User $user, WorkflowRequest $request): bool
    {
        return $user->can('requests.view') && $request->requester_id === $user->id && $this->view($user, $request);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WorkflowRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, WorkflowRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

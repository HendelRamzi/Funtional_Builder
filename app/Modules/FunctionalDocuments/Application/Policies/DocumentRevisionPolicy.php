<?php

namespace App\Modules\FunctionalDocuments\Application\Policies;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;

/** Les etats du workflow restent controles aussi dans les services transactionnels. */
class DocumentRevisionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('revisions.view');
    }

    public function view(User $user, DocumentRevision $revision): bool
    {
        return $this->viewAny($user) && $user->can('view', $revision->document);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, DocumentRevision $revision): bool
    {
        return $user->can('revisions.update') && $revision->status === 'draft' && $user->can('update', $revision->document);
    }

    public function publishDevelopment(User $user, DocumentRevision $revision): bool
    {
        return $user->can('revisions.publish-development') && $revision->document->project->lifecycle === 'development' && $user->can('update', $revision->document);
    }

    public function requestPublication(User $user, DocumentRevision $revision): bool
    {
        return $user->can('revisions.request-publication') && $revision->document->project->lifecycle === 'production' && $user->can('update', $revision->document);
    }

    public function reviewPublication(User $user, DocumentRevision $revision): bool
    {
        return $user->can('revisions.publish-production') && $user->hasRole(ApplicationRole::ProjectManager->value) && $revision->document->project->lifecycle === 'production' && $revision->document->project->project_manager_id === $user->id;
    }

    public function comment(User $user, DocumentRevision $revision): bool
    {
        return $user->can('comments.write') && $this->view($user, $revision);
    }

    public function delete(User $user, DocumentRevision $revision): bool
    {
        return $user->can('revisions.delete') && $this->view($user, $revision);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

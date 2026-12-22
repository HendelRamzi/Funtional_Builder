<?php

namespace App\Modules\FunctionalDocuments\Application\Policies;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;

/** Permissions globales et perimetre documentaire sont tous deux obligatoires. */
class FunctionalDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('documents.view');
    }

    public function view(User $user, FunctionalDocument $record): bool
    {
        return app(AccessScope::class)->documents(FunctionalDocument::query()->whereKey($record->id), $user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('documents.create');
    }

    public function createForProject(User $user, Project $project): bool
    {
        return $this->create($user) && $user->hasRole(ApplicationRole::ProjectManager->value) && $project->project_manager_id === $user->id;
    }

    public function update(User $user, FunctionalDocument $record): bool
    {
        return $user->can('documents.update') && $this->view($user, $record);
    }

    public function move(User $user, FunctionalDocument $record): bool
    {
        return $this->update($user, $record) && $this->createForProject($user, $record->project);
    }

    public function startRevision(User $user, FunctionalDocument $record): bool
    {
        return $user->can('revisions.create') && $this->update($user, $record);
    }

    public function assignEngineers(User $user, FunctionalDocument $record): bool
    {
        return $user->can('documents.assign') && $user->hasRole(ApplicationRole::ProjectManager->value) && $record->project->project_manager_id === $user->id;
    }

    public function delete(User $user, FunctionalDocument $record): bool
    {
        return $user->can('documents.delete') && $this->view($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

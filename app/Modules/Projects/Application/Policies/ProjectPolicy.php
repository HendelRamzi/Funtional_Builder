<?php

namespace App\Modules\Projects\Application\Policies;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\Projects\Infrastructure\Eloquent\Project;

/** Le chef gere son projet ; un ingenieur consulte le contexte de ses affectations. */
class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, Project $record): bool
    {
        return app(AccessScope::class)->projects(Project::query()->whereKey($record->id), $user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('projects.create');
    }

    public function update(User $user, Project $record): bool
    {
        return $user->can('projects.update') && $user->hasRole(ApplicationRole::ProjectManager->value) && Project::whereKey($record->id)->where('project_manager_id', $user->id)->exists();
    }

    public function startProduction(User $user, Project $record): bool
    {
        return $user->can('projects.production') && $this->update($user, $record);
    }

    public function delete(User $user, Project $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

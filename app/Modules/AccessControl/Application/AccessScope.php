<?php

namespace App\Modules\AccessControl\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\AccessPermission as Permission;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Database\Eloquent\Builder;

/** Memes perimetres pour les listes Filament, leurs filtres et les acces directs. */
final class AccessScope
{
    public function projects(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->can(Permission::ProjectsView->value)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $scope) use ($user): void {
            $scope->whereHas('documents.engineers', fn (Builder $engineers) => $engineers->whereKey($user->id));
            if ($user->hasRole(ApplicationRole::ProjectManager->value)) {
                $scope->orWhere('project_manager_id', $user->id);
            }
        });
    }

    public function documents(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->can(Permission::DocumentsView->value)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $scope) use ($user): void {
            $scope->whereHas('engineers', fn (Builder $engineers) => $engineers->whereKey($user->id));
            if ($user->hasRole(ApplicationRole::ProjectManager->value)) {
                $scope->orWhereHas('project', fn (Builder $projects) => $projects->where('project_manager_id', $user->id));
            }
        });
    }

    public function revisions(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->can(Permission::RevisionsView->value)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('functional_document_id', $this->documents(FunctionalDocument::query(), $user)->select('id'));
    }

    public function requests(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->can(Permission::RequestsView->value)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $scope) use ($user): void {
            // L'auteur d'une demande documentaire perd aussi cet acces si son affectation est retiree.
            $scope->where(fn (Builder $documentary) => $documentary->where('type', 'revision.publish')->where('subject_type', 'document_revision')->whereIn('subject_id', $this->revisions(DocumentRevision::query(), $user)->select('id')));
            $scope->orWhere(fn (Builder $generic) => $generic->where('type', '!=', 'revision.publish')->where(fn (Builder $participants) => $participants->where('requester_id', $user->id)->orWhere('assignee_id', $user->id)));
        });
    }

    public function users(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->can(Permission::UsersView->value)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->role(ApplicationRole::Engineer->value)->where(fn (Builder $engineers) => $engineers->where('created_by', $user->id)->orWhereHas('assignedDocuments.project', fn (Builder $projects) => $projects->where('project_manager_id', $user->id)));
    }
}

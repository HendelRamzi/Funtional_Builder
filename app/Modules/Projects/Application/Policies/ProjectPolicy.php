<?php

namespace App\Modules\Projects\Application\Policies;

use App\Models\User;
use App\Modules\Projects\Infrastructure\Eloquent\Project;

/** Accès partagé explicite pour la phase actuelle ; droits fins à introduire ultérieurement. */
class ProjectPolicy
{
    public function viewAny(?User $user): bool
    {
        return $user !== null;
    }

    public function view(?User $user, Project $record): bool
    {
        return $user !== null;
    }

    public function create(?User $user): bool
    {
        return $user !== null;
    }

    public function update(?User $user, Project $record): bool
    {
        return $user !== null;
    }

    public function delete(?User $user, Project $record): bool
    {
        return false;
    }

    public function deleteAny(?User $user): bool
    {
        return false;
    }
}

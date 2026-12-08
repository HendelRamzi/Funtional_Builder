<?php

namespace App\Modules\AccessControl\Application\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Administration explicite, verifiee par Filament et Laravel Gate. */
class AdministrationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.manage');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function attachAny(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function detachAny(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }
}

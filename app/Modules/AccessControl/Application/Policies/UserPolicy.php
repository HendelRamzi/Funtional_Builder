<?php

namespace App\Modules\AccessControl\Application\Policies;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;

/** Un chef peut creer des ingenieurs, sans administrer leurs droits globaux. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $record): bool
    {
        return app(AccessScope::class)->users(User::query()->whereKey($record->id), $user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    public function update(User $user, User $record): bool
    {
        return $user->can('users.update') && $this->view($user, $record);
    }

    public function delete(User $user, User $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

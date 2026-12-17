<?php

namespace App\Modules\AccessControl\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Attribution de roles exclusivement cote serveur, sans elevation possible pour un chef. */
final class SaveUser
{
    public function handle(User $actor, array $data, ?User $record = null): User
    {
        Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ?? User::class);
        $roles = $data['role_names'] ?? ($record?->roles()->pluck('name')->all() ?? [ApplicationRole::Engineer->value]);
        if (! $actor->isSuperAdmin()) {
            abort_unless($roles === [ApplicationRole::Engineer->value] && ($data['is_active'] ?? true), 403);
            $roles = [ApplicationRole::Engineer->value];
        }
        $values = Validator::make([...$data, 'role_names' => $roles], [
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($record?->id)],
            'password' => [$record ? 'nullable' : 'required', 'string', 'min:8'], 'is_active' => ['sometimes', 'boolean'],
            'role_names' => ['required', 'array', 'min:1'], 'role_names.*' => ['required', 'string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ])->validate();
        if ($record?->id === $actor->id && ((! ($values['is_active'] ?? true)) || ($actor->isSuperAdmin() && ! in_array(ApplicationRole::SuperAdmin->value, $roles, true)))) {
            throw ValidationException::withMessages(['role_names' => __('Conservez votre accès administrateur depuis cette session.')]);
        }

        return DB::transaction(function () use ($values, $roles, $actor, $record): User {
            $attributes = ['name' => $values['name'], 'email' => $values['email'], 'is_active' => $actor->isSuperAdmin() ? ($values['is_active'] ?? true) : true];
            if (filled($values['password'] ?? null)) {
                $attributes['password'] = $values['password'];
            }
            if ($record) {
                $record->update($attributes);
            } else {
                $record = User::create([...$attributes, 'created_by' => $actor->id]);
            }
            $record->syncRoles($roles);

            return $record;
        });
    }
}

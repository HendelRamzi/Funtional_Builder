<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** Fixtures explicites : un utilisateur ordinaire ne recoit jamais de droits par defaut. */
    public function withApplicationRole(ApplicationRole $role): static
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            if (! Role::where('name', $role->value)->where('guard_name', 'web')->exists()) {
                app(RolesAndPermissionsSeeder::class)->run();
            }
            $user->assignRole($role->value);
        });
    }

    public function superAdmin(): static
    {
        return $this->withApplicationRole(ApplicationRole::SuperAdmin);
    }

    public function projectManager(): static
    {
        return $this->withApplicationRole(ApplicationRole::ProjectManager);
    }

    public function engineer(): static
    {
        return $this->withApplicationRole(ApplicationRole::Engineer);
    }
}

<?php

namespace Database\Factories\Modules\Projects\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return ['name' => fake()->company(), 'code' => fake()->bothify('PR-###'), 'created_by' => User::factory(), 'project_manager_id' => User::factory()->projectManager()];
    }
}

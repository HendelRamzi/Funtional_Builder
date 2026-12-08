<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\RubricDefinitionVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RubricDefinitionVersion> */
class RubricDefinitionVersionFactory extends Factory
{
    protected $model = RubricDefinitionVersion::class;

    public function definition(): array
    {
        return ['rubric_id' => null, 'source_key' => fake()->uuid(), 'version_number' => 1, 'definition' => [], 'content_hash' => fake()->sha256(), 'created_by' => User::factory()];
    }
}

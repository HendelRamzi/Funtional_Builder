<?php

namespace Database\Factories\ContentConfiguration;

use App\Modules\ContentConfiguration\Domain\FamilyScope;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rubric>
 */
class RubricFactory extends Factory
{
    protected $model = Rubric::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => fake()->words(3, true),
            'family_scope' => FamilyScope::All,
            'definition' => ['groups' => [[
                'key' => 'body', 'label' => 'Contenu', 'allowed_blocks' => ['paragraph'],
            ]]],
        ];
    }
}

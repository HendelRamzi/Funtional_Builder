<?php

namespace Database\Factories\ContentConfiguration;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('equipment_########'),
            'label' => fake()->words(3, true),
            'section_code' => 'valve',
        ];
    }

    /** Permet aux tests de choisir explicitement la section concernée. */
    public function forSection(string $sectionCode): static
    {
        return $this->state(fn (): array => ['section_code' => $sectionCode]);
    }
}

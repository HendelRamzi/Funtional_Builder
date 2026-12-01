<?php

namespace Database\Factories\ContentConfiguration;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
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
            'family_code' => EquipmentFamily::Valve,
        ];
    }

    /** Permet aux tests de choisir explicitement la famille concernée. */
    public function forFamily(EquipmentFamily $family): static
    {
        return $this->state(fn (): array => ['family_code' => $family]);
    }
}

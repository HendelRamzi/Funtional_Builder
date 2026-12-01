<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentEquipmentFactory extends Factory
{
    protected $model = DocumentEquipment::class;

    public function definition(): array
    {
        return ['section_id' => DocumentSection::factory(), 'draft_id' => fn (array $attributes) => DocumentSection::findOrFail($attributes['section_id'])->draft_id, 'source_type_key' => 'test-valve', 'type_snapshot' => ['id' => 1, 'code' => 'TEST', 'label' => 'Valve', 'family' => 'valve', 'rubrics' => []], 'tag' => fake()->unique()->bothify('XV-###'), 'normalized_tag' => fn (array $attributes) => mb_strtolower($attributes['tag']), 'position' => 0];
    }
}

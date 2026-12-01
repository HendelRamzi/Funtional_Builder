<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRubric;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentRubricFactory extends Factory
{
    protected $model = DocumentRubric::class;

    public function definition(): array
    {
        return ['equipment_id' => DocumentEquipment::factory(), 'draft_id' => fn (array $attributes) => DocumentEquipment::findOrFail($attributes['equipment_id'])->draft_id, 'source_rubric_key' => 'test-rubric', 'definition_snapshot' => ['id' => 1, 'label' => 'Test', 'groups' => []], 'content' => [], 'position' => 0];
    }
}

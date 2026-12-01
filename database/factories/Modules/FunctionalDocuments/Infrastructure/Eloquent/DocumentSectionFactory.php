<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentSectionFactory extends Factory
{
    protected $model = DocumentSection::class;

    public function definition(): array
    {
        return ['draft_id' => DocumentDraft::factory(), 'family_code' => 'valve', 'label' => 'Valves', 'position' => 0];
    }
}

<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentDraftFactory extends Factory
{
    protected $model = DocumentDraft::class;

    public function definition(): array
    {
        return ['functional_document_id' => FunctionalDocument::factory()];
    }
}

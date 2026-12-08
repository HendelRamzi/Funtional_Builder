<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentElement> */
class DocumentElementFactory extends Factory
{
    protected $model = DocumentElement::class;

    public function definition(): array
    {
        return ['functional_document_id' => FunctionalDocument::factory(), 'kind' => 'section', 'created_by' => User::factory()];
    }
}

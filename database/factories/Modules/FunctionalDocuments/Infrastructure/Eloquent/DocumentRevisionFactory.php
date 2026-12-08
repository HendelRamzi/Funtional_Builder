<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentRevision> */
class DocumentRevisionFactory extends Factory
{
    protected $model = DocumentRevision::class;

    public function definition(): array
    {
        return ['functional_document_id' => FunctionalDocument::factory(), 'metadata_snapshot' => ['title' => 'Fonctionnel test', 'project' => ['name' => 'Projet', 'code' => 'P01']], 'numbering_scheme' => 'alphabetic', 'sequence_number' => 0, 'status' => 'draft', 'created_by' => User::factory()];
    }
}

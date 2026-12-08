<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentChange> */
class DocumentChangeFactory extends Factory
{
    protected $model = DocumentChange::class;

    public function definition(): array
    {
        return ['revision_id' => DocumentRevision::factory(), 'save_version' => 1, 'element_id' => fn (array $attributes) => DocumentElement::factory()->create(['functional_document_id' => DocumentRevision::findOrFail($attributes['revision_id'])->functional_document_id])->id, 'operation' => 'added', 'author_id' => User::factory()];
    }
}

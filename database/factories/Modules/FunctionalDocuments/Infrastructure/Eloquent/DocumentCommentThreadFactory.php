<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentCommentThread> */
class DocumentCommentThreadFactory extends Factory
{
    protected $model = DocumentCommentThread::class;

    public function definition(): array
    {
        return ['revision_id' => DocumentRevision::factory(), 'functional_document_id' => fn (array $attributes) => DocumentRevision::findOrFail($attributes['revision_id'])->functional_document_id, 'element_id' => fn (array $attributes) => DocumentElement::factory()->create(['functional_document_id' => $attributes['functional_document_id'], 'kind' => 'equipment'])->id, 'created_by' => User::factory()];
    }
}

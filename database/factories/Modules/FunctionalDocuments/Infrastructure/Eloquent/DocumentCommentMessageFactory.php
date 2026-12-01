<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentMessage;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentCommentMessageFactory extends Factory
{
    protected $model = DocumentCommentMessage::class;

    public function definition(): array
    {
        return ['thread_id' => DocumentCommentThread::factory(), 'author_id' => User::factory(), 'body' => fake()->sentence()];
    }
}

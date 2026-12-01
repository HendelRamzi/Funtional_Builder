<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** Données isolées pour les tests du module. */
class DocumentChangeFactory extends Factory
{
    protected $model = DocumentChange::class;

    public function definition(): array
    {
        return ['draft_id' => DocumentDraft::factory(), 'version' => 1, 'element_id' => (string) Str::uuid(), 'operation' => 'added', 'after' => ['text' => 'Exemple'], 'author_id' => User::factory()];
    }
}

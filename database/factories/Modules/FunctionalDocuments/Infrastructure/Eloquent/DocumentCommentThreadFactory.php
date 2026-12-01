<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** Données isolées pour les tests du module. */
class DocumentCommentThreadFactory extends Factory
{
    protected $model = DocumentCommentThread::class;

    public function definition(): array
    {
        return ['equipment_id' => DocumentEquipment::factory(), 'draft_id' => fn (array $attributes) => DocumentEquipment::findOrFail($attributes['equipment_id'])->draft_id, 'created_by' => User::factory()];
    }
}

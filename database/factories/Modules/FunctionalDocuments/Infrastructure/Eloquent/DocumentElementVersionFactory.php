<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentElementVersion> */
class DocumentElementVersionFactory extends Factory
{
    protected $model = DocumentElementVersion::class;

    public function definition(): array
    {
        return ['element_id' => DocumentElement::factory(), 'payload' => ['family' => 'valve', 'label' => 'Valves'], 'content_hash' => fake()->sha256(), 'created_by' => User::factory()];
    }
}

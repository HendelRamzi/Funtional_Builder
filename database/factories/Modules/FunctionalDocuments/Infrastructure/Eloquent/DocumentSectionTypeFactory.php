<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentSectionType> */
class DocumentSectionTypeFactory extends Factory
{
    protected $model = DocumentSectionType::class;

    public function definition(): array
    {
        return ['label' => $this->faker->unique()->words(3, true)];
    }
}

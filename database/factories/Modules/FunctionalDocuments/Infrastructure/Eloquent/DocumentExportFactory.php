<?php

namespace Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentExport;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DocumentExport> */
class DocumentExportFactory extends Factory
{
    protected $model = DocumentExport::class;

    public function definition(): array
    {
        return ['revision_id' => DocumentRevision::factory(), 'template_version' => '1', 'renderer_version' => '1', 'storage_disk' => 'local', 'path' => 'exports/test.docx', 'checksum' => fake()->sha256(), 'created_by' => User::factory()];
    }
}

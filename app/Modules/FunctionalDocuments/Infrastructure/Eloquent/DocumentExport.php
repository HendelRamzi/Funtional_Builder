<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentExportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Enregistrement documentaire indépendant des composants Filament. */
#[UseFactory(DocumentExportFactory::class)]
#[Fillable(['id', 'revision_id', 'template_version', 'renderer_version', 'storage_disk', 'path', 'checksum', 'created_by'])]
class DocumentExport extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'revision_id');
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Enregistrement documentaire indépendant des composants Filament. */
#[UseFactory(DocumentElementFactory::class)]
#[Fillable(['id', 'functional_document_id', 'kind', 'equipment_type_id', 'rubric_id', 'source_key', 'created_by'])]
class DocumentElement extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return [];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(FunctionalDocument::class, 'functional_document_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentElementVersion::class, 'element_id');
    }
}

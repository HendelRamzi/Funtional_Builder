<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['id', 'draft_id', 'family_code', 'label', 'position', 'deleted_individually', 'deleted_by', 'deleted_at'])]
#[UseFactory(DocumentSectionFactory::class)]
class DocumentSection extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'document_sections';

    protected function casts(): array
    {
        return ['deleted_individually' => 'boolean'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(DocumentDraft::class, 'draft_id');
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(DocumentEquipment::class, 'section_id')->orderBy('position');
    }
}

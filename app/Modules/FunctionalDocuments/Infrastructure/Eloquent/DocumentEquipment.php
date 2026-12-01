<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['id', 'draft_id', 'section_id', 'equipment_type_id', 'source_type_key', 'type_snapshot', 'tag', 'normalized_tag', 'description', 'position', 'deleted_individually', 'deleted_by', 'deleted_at'])]
#[UseFactory(DocumentEquipmentFactory::class)]
class DocumentEquipment extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'document_equipments';

    protected function casts(): array
    {
        return ['deleted_individually' => 'boolean', 'type_snapshot' => 'array'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(DocumentDraft::class, 'draft_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(DocumentSection::class, 'section_id')->withTrashed();
    }

    public function rubrics(): HasMany
    {
        return $this->hasMany(DocumentRubric::class, 'equipment_id')->orderBy('position');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(DocumentCommentThread::class, 'equipment_id');
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRubricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['id', 'draft_id', 'equipment_id', 'rubric_id', 'source_rubric_key', 'position', 'definition_snapshot', 'content', 'deleted_individually', 'deleted_by', 'deleted_at'])]
#[UseFactory(DocumentRubricFactory::class)]
class DocumentRubric extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'document_rubrics';

    protected function casts(): array
    {
        return ['deleted_individually' => 'boolean', 'definition_snapshot' => 'array', 'content' => 'array'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(DocumentDraft::class, 'draft_id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(DocumentEquipment::class, 'equipment_id')->withTrashed();
    }

    public function threads(): HasMany
    {
        return $this->hasMany(DocumentCommentThread::class, 'rubric_id');
    }
}

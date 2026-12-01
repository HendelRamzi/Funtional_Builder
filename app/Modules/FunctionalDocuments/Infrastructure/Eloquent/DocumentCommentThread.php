<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['id', 'draft_id', 'equipment_id', 'rubric_id', 'created_by', 'resolved_by', 'resolved_at'])]
#[UseFactory(DocumentCommentThreadFactory::class)]
class DocumentCommentThread extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'document_comment_threads';

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(DocumentDraft::class, 'draft_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DocumentCommentMessage::class, 'thread_id')->orderBy('created_at')->orderBy('id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(DocumentEquipment::class, 'equipment_id')->withTrashed();
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(DocumentRubric::class, 'rubric_id')->withTrashed();
    }
}

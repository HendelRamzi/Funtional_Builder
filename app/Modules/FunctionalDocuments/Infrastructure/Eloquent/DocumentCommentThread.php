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

/** La cible stable reste commentable même après retrait de la composition. */
#[UseFactory(DocumentCommentThreadFactory::class)]
#[Fillable(['id', 'revision_id', 'functional_document_id', 'element_id', 'context_version_id', 'created_by', 'resolved_by', 'resolved_at'])]
class DocumentCommentThread extends Model
{
    use HasFactory;
    use HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DocumentCommentMessage::class, 'thread_id')->orderBy('created_at')->orderBy('id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'revision_id');
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(DocumentElement::class, 'element_id');
    }
}

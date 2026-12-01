<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['id', 'thread_id', 'author_id', 'body', 'edited_at'])]
#[UseFactory(DocumentCommentMessageFactory::class)]
class DocumentCommentMessage extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'document_comment_messages';

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(DocumentCommentThread::class, 'thread_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}

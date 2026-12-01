<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['draft_id', 'version', 'element_id', 'operation', 'before', 'after', 'author_id'])]
#[UseFactory(DocumentChangeFactory::class)]
class DocumentChange extends Model
{
    use HasFactory;

    protected $table = 'document_changes';

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(DocumentDraft::class, 'draft_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}

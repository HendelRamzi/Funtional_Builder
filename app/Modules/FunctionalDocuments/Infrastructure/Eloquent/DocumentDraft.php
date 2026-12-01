<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['functional_document_id', 'version', 'reference_content', 'reference_initialized_at', 'lock_owner_id', 'lock_token', 'lock_expires_at'])]
#[UseFactory(DocumentDraftFactory::class)]
class DocumentDraft extends Model
{
    use HasFactory;

    protected $table = 'document_drafts';

    protected function casts(): array
    {
        return ['reference_content' => 'array', 'reference_initialized_at' => 'datetime', 'lock_expires_at' => 'datetime', 'version' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(FunctionalDocument::class, 'functional_document_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(DocumentSection::class, 'draft_id')->orderBy('position');
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(DocumentEquipment::class, 'draft_id');
    }

    public function rubrics(): HasMany
    {
        return $this->hasMany(DocumentRubric::class, 'draft_id');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(DocumentCommentThread::class, 'draft_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(DocumentChange::class, 'draft_id')->orderBy('version');
    }
}

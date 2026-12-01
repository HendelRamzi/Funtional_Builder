<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['project_id', 'title', 'created_by', 'updated_by'])]
#[UseFactory(FunctionalDocumentFactory::class)]
class FunctionalDocument extends Model
{
    use HasFactory;

    protected $table = 'functional_documents';

    protected function casts(): array
    {
        return [];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function draft(): HasOne
    {
        return $this->hasOne(DocumentDraft::class);
    }
}

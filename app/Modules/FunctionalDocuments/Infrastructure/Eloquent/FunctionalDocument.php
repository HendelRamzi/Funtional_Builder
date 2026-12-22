<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Enregistrement du module FunctionalDocuments, distinct du catalogue de configuration. */
#[Fillable(['project_id', 'title', 'created_by', 'updated_by', 'current_published_revision_id'])]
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

    public function revisionMetadata(): array
    {
        $project = $this->project;

        return [
            'document_id' => $this->id, 'title' => $this->title,
            'project' => ['id' => $project->id, 'name' => $project->name, 'code' => $project->code],
        ];
    }

    public function draft(): HasOne
    {
        return $this->hasOne(DocumentRevision::class)->whereIn('status', ['draft', 'submitted']);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class);
    }

    public function nextRevisionNumber(string $scheme): int
    {
        return ($this->revisions()->where('numbering_scheme', $scheme)->max('sequence_number') ?? -1) + 1;
    }

    public function currentPublishedRevision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'current_published_revision_id');
    }

    public function engineers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'functional_document_user')->withPivot('assigned_by')->withTimestamps();
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Une composition indépendante ; ses versions de contenu peuvent être partagées. */
#[Fillable(['functional_document_id', 'base_revision_id', 'numbering_scheme', 'sequence_number', 'status', 'save_version', 'metadata_snapshot', 'initial_reference', 'created_by', 'published_by', 'published_at'])]
#[UseFactory(DocumentRevisionFactory::class)]
class DocumentRevision extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['metadata_snapshot' => 'array', 'initial_reference' => 'array', 'purged_element_ids' => 'array', 'published_at' => 'datetime', 'save_version' => 'integer', 'sequence_number' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(FunctionalDocument::class, 'functional_document_id');
    }

    public function baseRevision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_revision_id');
    }

    public function hasComparisonReference(): bool
    {
        // Le manifeste d'une révision source supprimée garde l'identifiant de celle-ci.
        $referenceId = $this->base_revision_id ?? $this->initial_reference[0]['revision_id'] ?? $this->id;

        return (int) $referenceId !== $this->id;
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RevisionElement::class, 'revision_id')->orderBy('position')->orderBy('element_id');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(DocumentCommentThread::class, 'revision_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(DocumentChange::class, 'revision_id')->orderBy('id');
    }

    public function getLabelAttribute(): string
    {
        if ($this->numbering_scheme === 'numeric') {
            return (string) $this->sequence_number;
        }
        $number = $this->sequence_number + 1;
        $label = '';
        while ($number > 0) {
            $number--;
            $label = chr(65 + $number % 26).$label;
            $number = intdiv($number, 26);
        }

        return $label;
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Enregistrement documentaire indépendant des composants Filament. */
#[Fillable(['revision_id', 'functional_document_id', 'element_id', 'element_version_id', 'parent_element_id', 'position', 'family_key', 'normalized_tag', 'rubric_origin_key'])]
class RevisionElement extends Model
{
    protected function casts(): array
    {
        return [];
    }

    public $incrementing = false;

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentElementVersion::class, 'element_version_id');
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(DocumentElement::class, 'element_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'revision_id');
    }
}

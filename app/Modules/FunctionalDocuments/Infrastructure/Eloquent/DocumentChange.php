<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Models\User;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Enregistrement documentaire indépendant des composants Filament. */
#[UseFactory(DocumentChangeFactory::class)]
#[Fillable(['revision_id', 'save_version', 'element_id', 'operation', 'previous_version_id', 'new_version_id', 'details', 'author_id'])]
class DocumentChange extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(DocumentRevision::class, 'revision_id');
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(DocumentElement::class, 'element_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function previousVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentElementVersion::class, 'previous_version_id');
    }

    public function newVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentElementVersion::class, 'new_version_id');
    }
}

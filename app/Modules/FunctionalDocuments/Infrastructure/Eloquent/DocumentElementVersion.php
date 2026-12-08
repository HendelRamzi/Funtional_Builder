<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Valeur immuable référencée par les compositions documentaires. */
#[UseFactory(DocumentElementVersionFactory::class)]
#[Fillable(['id', 'element_id', 'definition_version_id', 'payload_schema_version', 'payload', 'content_hash', 'created_by'])]
class DocumentElementVersion extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Une version est immuable.'));
        static::deleting(fn () => throw new \LogicException('Une version référencée est conservée.'));
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(RubricDefinitionVersion::class, 'definition_version_id');
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(DocumentElement::class, 'element_id');
    }
}

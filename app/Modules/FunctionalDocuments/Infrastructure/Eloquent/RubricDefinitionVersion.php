<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\RubricDefinitionVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Valeur immuable référencée par les compositions documentaires. */
#[UseFactory(RubricDefinitionVersionFactory::class)]
#[Fillable(['id', 'rubric_id', 'source_key', 'version_number', 'definition', 'content_hash', 'created_by'])]
class RubricDefinitionVersion extends Model
{
    use HasFactory;
    use HasUuids;

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Une version est immuable.'));
        static::deleting(fn () => throw new \LogicException('Une version référencée est conservée.'));
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(Rubric::class, 'rubric_id');
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

#[Fillable(['label'])]
#[UseFactory(DocumentSectionTypeFactory::class)]
class DocumentSectionType extends Model
{
    /** @use HasFactory<DocumentSectionTypeFactory> */
    use HasFactory;

    use SoftDeletes;

    public static function options(?string $current = null): array
    {
        return static::withTrashed()->where(function ($query) use ($current): void {
            $query->whereNull('deleted_at')->orWhere('code', $current);
        })->inCatalogueOrder()->pluck('label', 'code')->all();
    }

    #[Scope]
    protected function inCatalogueOrder(Builder $query): void
    {
        $query->orderByRaw('position IS NULL')->orderBy('position')->orderBy('id');
    }

    /** Préserve les clés Livewire et l’ordre relatif des sections historiques. */
    public static function orderRows(array $rows, string $codeKey, array $catalogue): array
    {
        $positions = array_flip(array_keys($catalogue));
        uasort($rows, fn (array $left, array $right): int => ($positions[$left[$codeKey]] ?? PHP_INT_MAX) <=> ($positions[$right[$codeKey]] ?? PHP_INT_MAX));

        return $rows;
    }

    public static function assignmentRule(?string $current): Exists
    {
        return Rule::exists(self::class, 'code')->where(
            fn (QueryBuilder $query) => $query->where(fn (QueryBuilder $query) => $query->whereNull('deleted_at')->orWhere('code', $current)),
        );
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class, 'section_code', 'code');
    }

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $section): void {
            $section->code = 'section_'.Str::lower(Str::random(24));
        });
    }
}

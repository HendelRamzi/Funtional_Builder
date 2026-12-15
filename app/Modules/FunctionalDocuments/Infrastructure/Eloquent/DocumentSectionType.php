<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;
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
        })->orderBy('id')->pluck('label', 'code')->all();
    }

    public static function assignmentRule(?string $current): Exists
    {
        return Rule::exists(self::class, 'code')->where(
            fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('deleted_at')->orWhere('code', $current)),
        );
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class, 'section_code', 'code');
    }

    protected static function booted(): void
    {
        static::creating(function (self $section): void {
            $section->code = 'section_'.Str::lower(Str::random(24));
        });
    }
}

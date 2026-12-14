<?php

namespace App\Modules\FunctionalDocuments\Infrastructure\Eloquent;

use Database\Factories\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['label'])]
#[UseFactory(DocumentSectionTypeFactory::class)]
class DocumentSectionType extends Model
{
    /** @use HasFactory<DocumentSectionTypeFactory> */
    use HasFactory;

    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (self $section): void {
            $section->code = 'section_'.Str::lower(Str::random(24));
        });
    }
}

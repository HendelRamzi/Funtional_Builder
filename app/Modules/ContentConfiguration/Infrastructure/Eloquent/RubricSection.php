<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Domain\SectionScope;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Restriction d'une rubrique à une section du catalogue. */
#[Fillable(['section_code'])]
class RubricSection extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::saving(function (RubricSection $section): void {
            Validator::make($section->getAttributes(), [
                'section_code' => ['required', 'string', Rule::exists(DocumentSectionType::class, 'code')],
            ])->validate();
            if ($section->exists && $section->isDirty(['section_code', 'rubric_id'])) {
                $section->ensureUnusedSection();
            }
        });
        static::deleting(fn (RubricSection $section) => $section->ensureUnusedSection());
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(Rubric::class);
    }

    /** Une modification isolée ne doit pas invalider les équipements déjà associés. */
    private function ensureUnusedSection(): void
    {
        $rubric = Rubric::find($this->getRawOriginal('rubric_id'));
        if ($rubric?->section_scope === SectionScope::Restricted
            && $rubric->equipments()->where('section_code', $this->getRawOriginal('section_code'))->exists()) {
            throw ValidationException::withMessages(['sections' => __('Cette section est utilisée par un équipement associé.')]);
        }
    }
}

<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Domain\FamilyScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Autorisation d'une famille statique ; ne crée aucune famille administrable. */
#[Fillable(['family_code'])]
class RubricFamily extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::saving(function (RubricFamily $family): void {
            Validator::make($family->getAttributes(), [
                'family_code' => ['required', Rule::enum(EquipmentFamily::class)],
            ])->validate();
            if ($family->exists && $family->isDirty(['family_code', 'rubric_id'])) {
                $family->ensureUnusedFamily();
            }
        });
        static::deleting(fn (RubricFamily $family) => $family->ensureUnusedFamily());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['family_code' => EquipmentFamily::class];
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(Rubric::class);
    }

    /** Une modification isolée ne doit pas invalider les équipements déjà associés. */
    private function ensureUnusedFamily(): void
    {
        $rubric = Rubric::find($this->getRawOriginal('rubric_id'));
        if ($rubric?->family_scope === FamilyScope::Restricted
            && $rubric->equipments()->where('family_code', $this->getRawOriginal('family_code'))->exists()) {
            throw ValidationException::withMessages(['families' => 'Cette famille est utilisée par un équipement associé.']);
        }
    }
}

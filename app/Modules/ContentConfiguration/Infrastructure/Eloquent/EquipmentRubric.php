<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Vérifie aussi les associations écrites directement par une relation Eloquent. */
class EquipmentRubric extends Pivot
{
    protected $table = 'equipment_rubric';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::saving(function (EquipmentRubric $association): void {
            Validator::make($association->getAttributes(), [
                'position' => ['required', 'integer', 'min:0'],
            ])->validate();

            $equipment = Equipment::findOrFail($association->equipment_id);
            $rubric = Rubric::with('families')->findOrFail($association->rubric_id);
            if (! $rubric->allowsFamily($equipment->family_code)) {
                throw ValidationException::withMessages(['rubrics' => 'Cette rubrique est interdite pour cette famille.']);
            }
        });
    }
}

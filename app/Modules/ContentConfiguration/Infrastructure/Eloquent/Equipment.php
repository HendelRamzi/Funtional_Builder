<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use Database\Factories\ContentConfiguration\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Modèle de configuration ; aucun tag ni contenu d'équipement réel. */
#[Fillable(['code', 'label', 'family_code'])]
#[UseFactory(EquipmentFactory::class)]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    protected $table = 'equipments';

    protected static function booted(): void
    {
        static::saving(function (Equipment $equipment): void {
            Validator::make($equipment->getAttributes(), [
                'code' => ['required', 'string', 'max:100'],
                'label' => ['required', 'string', 'max:255'],
                'family_code' => ['required', Rule::enum(EquipmentFamily::class)],
            ])->validate();

            if ($equipment->exists && $equipment->isDirty('family_code')) {
                foreach ($equipment->rubrics()->with('families')->get() as $rubric) {
                    if (! $rubric->allowsFamily($equipment->family_code)) {
                        throw ValidationException::withMessages(['family_code' => 'Une rubrique associée interdit cette famille.']);
                    }
                }
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['family_code' => EquipmentFamily::class];
    }

    /** L'ordre appartient à l'association, jamais à la rubrique partagée. */
    public function rubrics(): BelongsToMany
    {
        return $this->belongsToMany(Rubric::class, 'equipment_rubric')
            ->using(EquipmentRubric::class)->withPivot('position')
            ->orderByPivot('position')->orderBy('rubrics.id');
    }
}

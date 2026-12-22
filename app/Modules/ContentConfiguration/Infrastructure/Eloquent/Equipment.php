<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Database\Factories\ContentConfiguration\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Modèle de configuration ; aucun tag ni contenu d'équipement réel. */
#[Fillable(['code', 'label', 'section_code', 'allows_equipment_text'])]
#[UseFactory(EquipmentFactory::class)]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    protected $table = 'equipments';

    protected $attributes = ['allows_equipment_text' => true];

    protected function casts(): array
    {
        return ['allows_equipment_text' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Equipment $equipment): void {
            Validator::make($equipment->getAttributes(), [
                'code' => ['required', 'string', 'max:100'],
                'label' => ['required', 'string', 'max:255'],
                'section_code' => ['required', 'string', DocumentSectionType::assignmentRule($equipment->getRawOriginal('section_code'))],
            ])->validate();

            if ($equipment->exists && $equipment->isDirty('section_code')) {
                foreach ($equipment->rubrics()->with('sections')->get() as $rubric) {
                    if (! $rubric->allowsSection($equipment->section_code)) {
                        throw ValidationException::withMessages(['section_code' => __('Une rubrique associée interdit cette section.')]);
                    }
                }
            }
        });
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(DocumentSectionType::class, 'section_code', 'code')->withTrashed();
    }

    /** L'ordre appartient à l'association, jamais à la rubrique partagée. */
    public function rubrics(): BelongsToMany
    {
        return $this->belongsToMany(Rubric::class, 'equipment_rubric')
            ->using(EquipmentRubric::class)->withPivot('position')
            ->orderByPivot('position')->orderBy('rubrics.id');
    }
}

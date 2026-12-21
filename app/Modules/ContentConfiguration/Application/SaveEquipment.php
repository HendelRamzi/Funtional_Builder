<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Enregistre le modèle et sa sélection ordonnée de rubriques dans la même transaction. */
final class SaveEquipment
{
    public function __construct(private SyncEquipmentRubrics $syncRubrics) {}

    /** @param array<string, mixed> $input */
    public function handle(array $input, ?Equipment $equipment = null): Equipment
    {
        $data = Validator::make($input, [
            'code' => ['required', 'string', 'max:100', Rule::unique('equipments', 'code')->ignore($equipment?->getKey())],
            'label' => ['required', 'string', 'max:255'],
            'section_code' => ['required', 'string', DocumentSectionType::assignmentRule($equipment?->section_code)],
            'rubric_selection' => ['present', 'array'],
            'allows_equipment_text' => ['sometimes', 'boolean'],
            'rubric_selection.*' => ['array:rubric_id'],
            'rubric_selection.*.rubric_id' => ['required', 'integer', 'distinct'],
        ])->validate();

        return DB::transaction(function () use ($data, $equipment): Equipment {
            $stored = $equipment?->exists
                ? Equipment::query()->lockForUpdate()->findOrFail($equipment->getKey())
                : new Equipment;

            // Une nouvelle section et sa nouvelle sélection sont validées ensemble.
            if ($stored->exists && $stored->section_code !== $data['section_code']) {
                $this->syncRubrics->handle($stored, []);
            }
            $stored->fill([
                'code' => $data['code'], 'label' => $data['label'], 'section_code' => $data['section_code'],
                ...array_intersect_key($data, ['allows_equipment_text' => true]),
            ])->save();
            $this->syncRubrics->handle($stored, array_column(array_values($data['rubric_selection']), 'rubric_id'));

            return $stored;
        }, 3);
    }
}

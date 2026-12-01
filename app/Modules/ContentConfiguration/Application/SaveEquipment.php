<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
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
            'family_code' => ['required', Rule::enum(EquipmentFamily::class)],
            'rubric_selection' => ['present', 'array'],
            'rubric_selection.*' => ['array:rubric_id'],
            'rubric_selection.*.rubric_id' => ['required', 'integer', 'distinct'],
        ])->validate();

        return DB::transaction(function () use ($data, $equipment): Equipment {
            $stored = $equipment?->exists
                ? Equipment::query()->lockForUpdate()->findOrFail($equipment->getKey())
                : new Equipment;

            // Une nouvelle famille et sa nouvelle sélection sont validées ensemble.
            if ($stored->exists && $stored->family_code->value !== $data['family_code']) {
                $this->syncRubrics->handle($stored, []);
            }
            $stored->fill([
                'code' => $data['code'], 'label' => $data['label'], 'family_code' => $data['family_code'],
            ])->save();
            $this->syncRubrics->handle($stored, array_column(array_values($data['rubric_selection']), 'rubric_id'));

            return $stored;
        }, 3);
    }
}

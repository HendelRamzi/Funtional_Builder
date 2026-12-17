<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Remplace la sélection ordonnée en une opération atomique, après validation complète. */
final class SyncEquipmentRubrics
{
    /** @param array<int, int> $rubricIds */
    public function handle(Equipment $equipment, array $rubricIds): void
    {
        Validator::make(['rubrics' => $rubricIds], [
            'rubrics' => ['present', 'array', 'list'],
            'rubrics.*' => ['required', 'integer', 'distinct'],
        ])->validate();

        DB::transaction(function () use ($equipment, $rubricIds): void {
            $stored = Equipment::query()->lockForUpdate()->findOrFail($equipment->getKey());
            $rubrics = Rubric::with('sections')->whereIn('id', $rubricIds)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $associations = [];
            foreach ($rubricIds as $position => $id) {
                $rubric = $rubrics->get($id);
                if (! $rubric || ! $rubric->allowsSection($stored->section_code)) {
                    throw ValidationException::withMessages(['rubrics' => __('Une rubrique est introuvable ou interdite pour cette section.')]);
                }
                $associations[$id] = ['position' => $position];
            }
            $stored->rubrics()->sync($associations);
        }, 3);
        $equipment->unsetRelation('rubrics');
    }
}

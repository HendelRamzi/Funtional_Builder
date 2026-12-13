<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;

/** Frontière de lecture : aucun modèle Eloquent ne sort vers le compositeur. */
final class GetEquipmentConfigurations
{
    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return Equipment::with(['rubrics.families'])->orderBy('label')->get()
            ->mapWithKeys(fn (Equipment $equipment): array => [$equipment->id => [
                'id' => $equipment->id, 'code' => $equipment->code, 'label' => $equipment->label,
                'family' => $equipment->family_code->value,
                'rubrics' => $equipment->rubrics
                    ->filter(fn ($rubric): bool => $rubric->allowsFamily($equipment->family_code))
                    ->map(fn ($rubric): array => $rubric->compiledDefinition()->toArray())->values()->all(),
            ]])->all();
    }

    /** @return array<string, string> */
    public function families(): array
    {
        return EquipmentFamily::options();
    }

    public function withNewRubrics(array $snapshot, ?array $current): array
    {
        if ($current === null || $snapshot['family'] !== $current['family']) {
            return $snapshot;
        }

        $snapshot['rubrics'] = array_values(
            array_column($snapshot['rubrics'], null, 'id') + array_column($current['rubrics'], null, 'id'),
        );

        return $snapshot;
    }
}

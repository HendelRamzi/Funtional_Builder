<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;

/** Frontière de lecture : aucun modèle Eloquent ne sort vers le compositeur. */
final class GetEquipmentConfigurations
{
    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return Equipment::with(['rubrics.sections'])->orderBy('label')->get()
            ->mapWithKeys(fn (Equipment $equipment): array => [$equipment->id => [
                'id' => $equipment->id, 'code' => $equipment->code, 'label' => $equipment->label,
                'section_code' => $equipment->section_code,
                'rubrics' => [
                    ...($equipment->allows_equipment_text ? [EquipmentText::definition()] : []),
                    ...$equipment->rubrics
                        ->filter(fn ($rubric): bool => $rubric->allowsSection($equipment->section_code))
                        ->map(fn ($rubric): array => $rubric->compiledDefinition()->toArray())->values()->all(),
                ],
            ]])->all();
    }

    /** @return array<string, string> */
    public function sections(): array
    {
        return DocumentSectionType::options();
    }

    public function rubricDefinitions(array $catalogue, array $savedRubricIds): array
    {
        $definitions = collect($catalogue)->pluck('rubrics')->collapse()->keyBy('id')->all();
        $missingIds = array_diff(array_unique($savedRubricIds), array_keys($definitions));

        if ($missingIds !== []) {
            $definitions += Rubric::query()->whereKey($missingIds)->get()
                ->mapWithKeys(fn (Rubric $rubric): array => [$rubric->id => $rubric->compiledDefinition()->toArray()])
                ->all();
        }

        return $definitions;
    }

    /** Conserve les formats enregistrés et actualise les règles des groupes compatibles. */
    public function withNewGroups(array $snapshot, ?array $current): array
    {
        if ($current === null) {
            return $snapshot;
        }

        $groups = array_column($snapshot['groups'], null, 'key');
        $currentGroups = array_column($current['groups'], null, 'key');
        foreach (array_intersect_key($currentGroups, $groups) as $key => $group) {
            if ($groups[$key]['allowed_blocks'] !== $group['allowed_blocks']
                || $groups[$key]['item_format'] !== $group['item_format']) {
                continue;
            }

            if ($group['optional'] ?? false) {
                $groups[$key]['optional'] = true;
                $groups[$key]['required'] = false;
                $groups[$key]['label'] = $group['label'];
            } elseif (! ($groups[$key]['optional'] ?? false)) {
                $groups[$key]['required'] = $group['required'];
            }
        }
        $snapshot['groups'] = array_values($groups + $currentGroups);

        return $snapshot;
    }

    public function withNewRubrics(array $snapshot, ?array $current): array
    {
        if ($current === null || ($snapshot['section_code'] ?? $snapshot['family'] ?? null) !== $current['section_code']) {
            return $snapshot;
        }

        $snapshot['rubrics'] = array_values(
            array_column($snapshot['rubrics'], null, 'id') + array_column($current['rubrics'], null, 'id'),
        );

        return $snapshot;
    }
}

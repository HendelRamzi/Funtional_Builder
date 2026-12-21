<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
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
                'rubrics' => $equipment->rubrics
                    ->filter(fn ($rubric): bool => $rubric->allowsSection($equipment->section_code))
                    ->map(fn ($rubric): array => $rubric->compiledDefinition()->toArray())->values()->all(),
            ]])->all();
    }

    /** @return array<string, string> */
    public function sections(): array
    {
        return DocumentSectionType::options();
    }

    /** Conserve les formats des groupes enregistrés et ajoute les nouvelles clés du catalogue. */
    public function withNewGroups(array $snapshot, ?array $current): array
    {
        if ($current !== null) {
            $snapshot['groups'] = array_values(
                array_column($snapshot['groups'], null, 'key') + array_column($current['groups'], null, 'key'),
            );
        }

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

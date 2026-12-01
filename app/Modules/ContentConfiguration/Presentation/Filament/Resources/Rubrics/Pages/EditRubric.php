<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages;

use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\HandlesConfigurationValidation;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\RubricResource;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Schemas\RubricForm;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Réhydrate le Builder sans modifier le schéma conservé en base. */
class EditRubric extends EditRecord
{
    use HandlesConfigurationValidation;

    protected static string $resource = RubricResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['families'] = $this->getRecord()->families->pluck('family_code')
            ->map(fn ($family): string => $family->value)->all();
        $data['definition']['groups'] = array_map(
            function (array $group): array {
                $group['block_type'] = $group['allowed_blocks'][0];
                unset($group['allowed_blocks']);

                return ['type' => 'group', 'data' => $group];
            },
            $data['definition']['groups'],
        );

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->persistConfiguration(fn (): Model => app(SaveRubric::class)->handle(RubricForm::configurationData($data), $record));
    }
}

<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages;

use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\HandlesConfigurationValidation;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\EquipmentResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Conserve l'ordre enregistré lors du chargement et de la modification. */
class EditEquipment extends EditRecord
{
    use HandlesConfigurationValidation;

    protected static string $resource = EquipmentResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['rubric_selection'] = $this->getRecord()->rubrics
            ->map(fn (Rubric $rubric): array => ['rubric_id' => $rubric->id])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->persistConfiguration(fn (): Model => app(SaveEquipment::class)->handle($data, $record));
    }
}

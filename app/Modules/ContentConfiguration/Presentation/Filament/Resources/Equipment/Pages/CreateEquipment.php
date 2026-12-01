<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages;

use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\HandlesConfigurationValidation;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\EquipmentResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Le type et ses associations sont créés atomiquement. */
class CreateEquipment extends CreateRecord
{
    use HandlesConfigurationValidation;

    protected static string $resource = EquipmentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->persistConfiguration(fn (): Model => app(SaveEquipment::class)->handle($data));
    }
}

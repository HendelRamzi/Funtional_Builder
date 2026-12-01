<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages;

use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\HandlesConfigurationValidation;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\RubricResource;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Schemas\RubricForm;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Délègue l'écriture au module pour conserver ses validations serveur. */
class CreateRubric extends CreateRecord
{
    use HandlesConfigurationValidation;

    protected static string $resource = RubricResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->persistConfiguration(fn (): Model => app(SaveRubric::class)->handle(RubricForm::configurationData($data)));
    }
}

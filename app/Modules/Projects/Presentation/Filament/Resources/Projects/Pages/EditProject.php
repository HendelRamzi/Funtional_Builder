<?php

namespace App\Modules\Projects\Presentation\Filament\Resources\Projects\Pages;

use App\Modules\Projects\Application\SaveProject;
use App\Modules\Projects\Presentation\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Métadonnées minimales ; aucune suppression n'est exposée. */
class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveProject::class)->handle(auth()->user(), $data, $record);
    }
}

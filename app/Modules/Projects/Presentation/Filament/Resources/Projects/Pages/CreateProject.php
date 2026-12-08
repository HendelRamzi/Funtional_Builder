<?php

namespace App\Modules\Projects\Presentation\Filament\Resources\Projects\Pages;

use App\Modules\Projects\Application\SaveProject;
use App\Modules\Projects\Presentation\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** La création attribue toujours l'auteur côté serveur. */
class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveProject::class)->handle(auth()->user(), $data);
    }
}

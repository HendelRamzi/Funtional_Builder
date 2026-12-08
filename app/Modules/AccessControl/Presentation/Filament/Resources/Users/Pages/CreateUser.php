<?php

namespace App\Modules\AccessControl\Presentation\Filament\Resources\Users\Pages;

use App\Modules\AccessControl\Application\SaveUser;
use App\Modules\AccessControl\Presentation\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Les roles sont attribues dans le service, sans sauvegarde implicite de relation. */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveUser::class)->handle(auth()->user(), $data);
    }
}

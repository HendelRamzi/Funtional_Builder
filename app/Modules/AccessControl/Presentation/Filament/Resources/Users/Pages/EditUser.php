<?php

namespace App\Modules\AccessControl\Presentation\Filament\Resources\Users\Pages;

use App\Modules\AccessControl\Application\SaveUser;
use App\Modules\AccessControl\Presentation\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Les roles sont attribues dans le service, sans sauvegarde implicite de relation. */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role_names'] = $this->record->roles()->pluck('name')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveUser::class)->handle(auth()->user(), $data, $record);
    }
}

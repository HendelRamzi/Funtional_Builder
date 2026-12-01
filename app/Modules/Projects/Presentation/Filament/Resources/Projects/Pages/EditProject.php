<?php

namespace App\Modules\Projects\Presentation\Filament\Resources\Projects\Pages;

use App\Modules\Projects\Presentation\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\EditRecord;

/** Métadonnées minimales ; aucune suppression n'est exposée. */
class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;
}

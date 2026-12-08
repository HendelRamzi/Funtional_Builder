<?php

namespace App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\Pages;

use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Resources\Pages\ListRecords;

/** Boite des requetes de tous les domaines enregistres. */
class ListWorkflowRequests extends ListRecords
{
    protected static string $resource = WorkflowRequestResource::class;
}

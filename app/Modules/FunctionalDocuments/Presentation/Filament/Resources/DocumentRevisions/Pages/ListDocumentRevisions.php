<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use Filament\Resources\Pages\ListRecords;

/** Liste transversale des brouillons, demandes en attente et revisions publiees. */
class ListDocumentRevisions extends ListRecords
{
    protected static string $resource = DocumentRevisionResource::class;
}

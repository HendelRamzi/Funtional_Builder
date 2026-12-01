<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** La création attribue toujours l'auteur côté serveur. */
class CreateFunctionalDocument extends CreateRecord
{
    protected static string $resource = FunctionalDocumentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(\App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument::class)->handle(auth()->user(), (int) $data['project_id'], $data['title']);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('compose', ['record' => $this->record]);
    }
}

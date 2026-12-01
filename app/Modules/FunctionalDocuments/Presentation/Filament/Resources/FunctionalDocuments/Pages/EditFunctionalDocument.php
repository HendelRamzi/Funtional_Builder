<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Métadonnées minimales ; aucune suppression n'est exposée. */
class EditFunctionalDocument extends EditRecord
{
    protected static string $resource = FunctionalDocumentResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $draft = $record->draft()->lockForUpdate()->firstOrFail();
            if ($draft->lock_expires_at?->isFuture()) {
                throw ValidationException::withMessages(['data.title' => 'Le constructeur est en cours d’édition. Libérez son verrou avant de modifier les métadonnées.']);
            }
            $record->update(['title' => $data['title'], 'updated_by' => auth()->id()]);

            return $record;
        });
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Métadonnées minimales ; aucune suppression n'est exposée. */
class EditFunctionalDocument extends EditRecord
{
    protected static string $resource = FunctionalDocumentResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        Gate::authorize('update', $record);

        return DB::transaction(function () use ($record, $data) {
            $draft = $record->draft()->first();
            if ($draft?->status === 'submitted') {
                throw ValidationException::withMessages(['data.title' => 'La révision est en attente de publication.']);
            }
            $record->update(['title' => $data['title'], 'updated_by' => auth()->id()]);

            if ($draft) {
                $metadata = $draft->metadata_snapshot;
                $metadata['title'] = $data['title'];
                $draft->update(['metadata_snapshot' => $metadata, 'save_version' => $draft->save_version + 1]);
            }

            return $record;
        });
    }
}

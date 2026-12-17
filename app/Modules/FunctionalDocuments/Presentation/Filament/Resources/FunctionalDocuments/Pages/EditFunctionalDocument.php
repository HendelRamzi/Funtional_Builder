<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Métadonnées et actions sur le fonctionnel. */
class EditFunctionalDocument extends EditRecord
{
    protected static string $resource = FunctionalDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('startRevision')->label(__('Créer une révision'))
                ->visible(fn (): bool => ! $this->getRecord()->revisions()->exists() && auth()->user()->can('startRevision', $this->getRecord()))
                ->action(function (): void {
                    $revision = app(RevisionWorkflow::class)->start($this->getRecord(), auth()->user());
                    $this->redirect(FunctionalDocumentResource::getUrl('compose', ['record' => $this->getRecord(), 'revision' => $revision->id]));
                }),
            DeleteAction::make()
                ->modalDescription(__('Suppression définitive du fonctionnel et de toutes ses révisions.'))
                ->using(fn (FunctionalDocument $record): bool => app(DeleteDocument::class)->handle($record, auth()->user())),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        Gate::authorize('update', $record);

        return DB::transaction(function () use ($record, $data) {
            $draft = $record->draft()->first();
            if ($draft?->status === 'submitted') {
                throw ValidationException::withMessages(['data.title' => __('La révision est en attente de publication.')]);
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

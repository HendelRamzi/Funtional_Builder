<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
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
        $updated = DB::transaction(function () use ($record, $data): FunctionalDocument {
            $record = FunctionalDocument::query()->lockForUpdate()->findOrFail($record->id);
            Gate::authorize('update', $record);
            $draft = $record->draft()->lockForUpdate()->first();
            if ($draft?->status === 'submitted') {
                throw ValidationException::withMessages(['data.title' => __('La révision est en attente de publication.')]);
            }
            $destinationId = (int) ($data['project_id'] ?? $record->project_id);
            $moved = $destinationId !== (int) $record->project_id;
            if ($moved) {
                Gate::authorize('move', $record);
                $project = Project::findOrFail($destinationId);
                Gate::authorize('createForProject', [FunctionalDocument::class, $project]);
                $record->project()->associate($project);
            }
            $record->update(['title' => $data['title'], 'updated_by' => auth()->id()]);

            if ($draft) {
                $changes = [
                    'metadata_snapshot' => [...($draft->metadata_snapshot ?? []), ...$record->revisionMetadata()],
                    'save_version' => $draft->save_version + 1,
                ];
                $scheme = $record->project->lifecycle === 'production' ? 'numeric' : 'alphabetic';
                if ($moved && $draft->numbering_scheme !== $scheme) {
                    $changes['numbering_scheme'] = $scheme;
                    $changes['sequence_number'] = $record->nextRevisionNumber($scheme);
                }
                $draft->update($changes);
            }

            return $record;
        }, 3);

        $record->setRawAttributes($updated->getAttributes(), true)->unsetRelations();

        return $record;
    }
}

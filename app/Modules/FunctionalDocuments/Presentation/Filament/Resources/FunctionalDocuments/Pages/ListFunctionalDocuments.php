<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Application\ImportFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Presentation\Filament\Concerns\ReviewsWordImport;
use App\Modules\FunctionalDocuments\Presentation\Filament\DocumentTableFilters;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ListFunctionalDocuments extends ListRecords
{
    use ReviewsWordImport;

    protected static string $resource = FunctionalDocumentResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('Tous')),
            'mine' => Tab::make(__('Mes fonctionnels'))->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereHas('engineers', fn (Builder $users): Builder => $users->whereKey(auth()->id()))),
            'draft' => Tab::make(__('Brouillons en cours'))->modifyQueryUsing(fn (Builder $query): Builder => DocumentTableFilters::documentState($query, 'draft')),
            'submitted' => Tab::make(__('En attente de publication'))->modifyQueryUsing(fn (Builder $query): Builder => DocumentTableFilters::documentState($query, 'submitted')),
        ];
    }

    protected function canImportWord(): bool
    {
        return FunctionalDocumentResource::canCreate();
    }

    protected function openWordImportConfirmation(): void
    {
        $this->replaceMountedAction('wordImportCreate');
    }

    protected function wordImportDefaultTypeCodes(): array
    {
        return ['motor' => ['Mot'], 'valve' => ['ValvAut', 'VlvAut']];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importWord')->label(__('Importar'))->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')->authorize(fn (): bool => FunctionalDocumentResource::canCreate())
                ->modalHeading(__('Importer un document Word'))
                ->modalSubmitActionLabel(__('Analyser le document'))
                ->schema($this->wordImportUploadFields())->action(fn (array $data) => $this->previewWordImport($data['document'], $data['template'] ?? '')),
            CreateAction::make(),
        ];
    }

    public function wordImportCreateAction(): Action
    {
        return Action::make('wordImportCreate')
            ->authorize(fn (): bool => FunctionalDocumentResource::canCreate() && $this->wordImportKey !== null)
            ->modalHeading(__('Créer le fonctionnel importé'))
            ->modalSubmitActionLabel(__('Créer le fonctionnel'))
            ->extraModalFooterActions([
                Action::make('backToWordReview')->label(__('Retour à l’aperçu'))->color('gray')
                    ->action(fn () => $this->replaceMountedAction('wordImportPreview')),
            ])
            ->fillForm(fn (): array => ['title' => $this->wordImportTitle])
            ->modalContent(fn (): View => view('filament.pages.partials.document-validation-summary', [
                'validationErrors' => $this->wordImportErrors,
                'validationSummaryId' => 'word-import-validation',
            ]))
            ->schema(fn (): array => [
                Group::make([
                    Select::make('project_id')->label(__('Projet'))->required()->searchable()
                        ->options(fn (): array => $this->wordImportProjectOptions()),
                    TextInput::make('title')->label(__('Nom du fonctionnel'))->required()->trim()->maxLength(255),
                ])->columns(['md' => 2]),
                ...$this->wordImportTypeFields(),
                Checkbox::make('accept_omissions')->label(__('Créer le brouillon avec le contenu affiché dans l’arbre.'))
                    ->helperText(__('Les passages qui n’ont pas pu être associés resteront hors du brouillon.'))
                    ->visible($this->wordImportHasOmissions(...))->accepted($this->wordImportHasOmissions(...)),
            ])
            ->action(function (array $data, Action $action): void {
                $this->wordImportErrors = [];
                if ($this->wordImportHasOmissions() && ! ($data['accept_omissions'] ?? false)) {
                    throw ValidationException::withMessages([
                        $this->getMountedActionSchema()->getStatePath().'.accept_omissions' => __('Confirmez le contenu à importer.'),
                    ]);
                }

                $report = new RevisionValidationReport;
                try {
                    $document = app(ImportFunctionalDocument::class)->handle(
                        auth()->user(), (int) $data['project_id'], $data['title'],
                        $this->wordImportKey, $this->wordImportState(), $data['types'] ?? [],
                        report: $report,
                    );
                } catch (ValidationException $exception) {
                    $messages = array_diff(array_merge(...array_values($exception->errors())), array_column($report->errors, 'message'));
                    $this->wordImportErrors = [
                        ...$report->errors,
                        ...array_map(fn (string $message): array => ['message' => $message], $messages),
                    ];
                    $action->halt();
                }

                Notification::make()->title(__('Fonctionnel importé'))->success()->send();
                $this->redirect(FunctionalDocumentResource::getUrl('compose', ['record' => $document]));
            });
    }

    private function wordImportProjectOptions(): array
    {
        $user = auth()->user();

        return app(AccessScope::class)->projects(Project::query(), $user)
            ->when(! $user->isSuperAdmin(), fn (Builder $query): Builder => $query->where('project_manager_id', $user->id))
            ->orderBy('name')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn (Project $project): array => [$project->id => $project->name.' · '.$project->code])->all();
    }

    private function wordImportTypeFields(): array
    {
        $this->wordImportMissingTypes ??= app(ImportFunctionalDocument::class)->missingTypes($this->wordImportState());
        $fields = [];
        foreach ($this->wordImportMissingTypes as $id => $entry) {
            $fields[] = Select::make('types.'.$id)->label(__('Type d’équipement · :tag', ['tag' => $entry['tag']]))
                ->options($entry['options'])->searchable()->required()
                ->helperText($entry['options'] === [] ? __('Aucun type compatible dans le catalogue.') : null);
        }

        return $fields;
    }
}

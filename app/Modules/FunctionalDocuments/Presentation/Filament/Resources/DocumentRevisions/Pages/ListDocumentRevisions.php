<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Application\ImportWordRevision;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Concerns\ReviewsWordImport;
use App\Modules\FunctionalDocuments\Presentation\Filament\DocumentTableFilters;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Liste transversale des brouillons, demandes en attente et revisions publiees. */
class ListDocumentRevisions extends ListRecords
{
    use ReviewsWordImport;

    protected static string $resource = DocumentRevisionResource::class;

    #[Locked]
    public ?int $revisionImportDocument = null;

    #[Locked]
    public array $revisionImportSnapshot = [];

    #[Locked]
    public bool $revisionImportComplete = false;

    #[Locked]
    public string $revisionImportFilename = '';

    protected array $revisionImportPlans = [];

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('Toutes')),
            'submitted' => Tab::make(__('En attente'))->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'submitted')),
            'current' => Tab::make(__('Versions en vigueur'))->modifyQueryUsing(fn (Builder $query): Builder => DocumentTableFilters::publishedVersion($query, current: true)),
            'recent' => Tab::make(__('Publiées récemment'))->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('status', 'published')->where('published_at', '>=', today()->subDays(6))),
        ];
    }

    protected function canImportWord(): bool
    {
        return auth()->user()->can('documents.update') && auth()->user()->can('revisions.update');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importRevision')->label(__('Importer une révision'))->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize($this->canImportWord(...))
                ->modalHeading(__('Importer une révision Word'))
                ->modalSubmitActionLabel(__('Analyser le document'))
                ->schema([
                    Select::make('functional_document_id')->label(__('Fonctionnel'))->searchable()->required()
                        ->options(fn (): array => $this->importableDocuments()->with('project:id,name')->orderBy('title')->get()
                            ->mapWithKeys(fn (FunctionalDocument $document): array => [$document->id => $document->title.' · '.$document->project->name])->all()),
                    Select::make('mode')->label(__('Contenu du Word'))->options([
                        'partial' => __('Word partiel'), 'complete' => __('Word complet'),
                    ])->default('partial')->required()
                        ->helperText(__('Le mode complet propose aussi les suppressions à confirmer.')),
                    ...$this->wordImportUploadFields(),
                ])
                ->action(function (array $data): void {
                    $document = $this->importableDocuments()->findOrFail($data['functional_document_id']);
                    try {
                        $snapshot = app(ImportWordRevision::class)->snapshot(auth()->user(), $document);
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages([
                            $this->getMountedActionSchema()->getStatePath().'.functional_document_id' => $exception->getMessage(),
                        ]);
                    }
                    $this->revisionImportDocument = $document->id;
                    $this->revisionImportSnapshot = $snapshot;
                    $this->revisionImportComplete = $data['mode'] === 'complete';
                    $file = $data['document'] ?? null;
                    $this->revisionImportFilename = $file instanceof TemporaryUploadedFile
                        ? Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, '')
                        : '';
                    $this->previewWordImport($file, $data['template'] ?? '');
                }),
        ];
    }

    protected function openWordImportConfirmation(): void
    {
        $this->replaceMountedAction('wordImportRevisionPlan');
    }

    protected function wordImportProceedLabel(): string
    {
        return __('Comparer avec la révision');
    }

    public function wordImportRevisionPlanAction(): Action
    {
        return Action::make('wordImportRevisionPlan')
            ->authorize(fn (): bool => $this->canImportWord() && $this->revisionImportDocument !== null && $this->wordImportKey !== null)
            ->modalHeading(__('Comparer le Word et la révision'))
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel(__('Enregistrer dans le brouillon'))
            ->extraModalFooterActions([
                Action::make('backToWordReview')->label(__('Retour au texte Word'))->color('gray')
                    ->action(fn () => $this->replaceMountedAction('wordImportPreview')),
            ])
            ->modalContent(fn (): View => view('filament.pages.partials.word-revision-comparison', [
                'plan' => $this->comparison(),
                'filename' => $this->revisionImportFilename,
                'warnings' => $this->wordImportWarnings,
                'protectedDeletions' => $this->revisionImportComplete && (
                    ($this->wordImportDeletionProtection['absent'] ?? false) || ($this->wordImportDeletionProtection['sections'] ?? []) !== []
                ),
                'validationErrors' => $this->wordImportErrors,
            ]))
            ->schema($this->revisionImportFields(...))
            ->action(function (array $data, Action $action): void {
                $report = new RevisionValidationReport;
                $this->wordImportErrors = [];
                try {
                    $revision = app(ImportWordRevision::class)->apply(
                        auth()->user(), $this->revisionImportDocument, $this->revisionImportSnapshot,
                        $this->wordImportState(), $this->revisionImportComplete, $data, $this->revisionImportFilename, $report,
                        $this->wordImportDeletionProtection,
                    );
                } catch (ValidationException $exception) {
                    $messages = array_diff(array_merge(...array_values($exception->errors())), array_column($report->errors, 'message'));
                    $this->wordImportErrors = [
                        ...$report->errors,
                        ...array_map(fn (string $message): array => ['message' => $message], $messages),
                    ];
                    $action->halt();
                }

                Notification::make()->title(__('Révision importée dans le brouillon'))->success()->send();
                $this->redirect(FunctionalDocumentResource::getUrl('compose', ['record' => $revision->functional_document_id, 'revision' => $revision->id]));
            });
    }

    private function revisionImportFields(): array
    {
        $plan = $this->comparison();
        if (isset($plan['error'])) {
            return [];
        }

        $fields = [];
        foreach ($plan['matches'] as $id => $match) {
            $fields[] = Select::make('matches.'.$id)->label(__('Identifier :label', ['label' => $match['label']]))->options($match['options'])->searchable()->live()->required()
                ->afterStateUpdated(fn (Set $set) => $set('confirm_deletions', false));
        }
        foreach ($plan['types'] as $id => $type) {
            $fields[] = Select::make('types.'.$id)->label(__('Type d’équipement · :tag', ['tag' => $type['tag']]))
                ->options($type['options'])->searchable()->required()
                ->helperText($type['options'] === [] ? __('Aucun type compatible dans le catalogue.') : null);
        }
        foreach ($plan['changes'] as $id => $change) {
            if ($change['conflict']) {
                $fields[] = Select::make('choices.'.$id)->label($change['label'])->options([
                    'keep' => __('Garder le brouillon'), 'word' => __('Prendre le Word'),
                ])->live()->required()->afterStateUpdated(fn (Set $set) => $set('confirm_deletions', false));
            }
        }
        if (collect($plan['changes'])->contains(fn (array $change): bool => $change['operation'] === 'deleted' && $change['choice'] !== 'keep')) {
            $fields[] = Checkbox::make('confirm_deletions')->label(__('Confirmer les suppressions affichées'))->accepted();
        }

        return $fields;
    }

    private function comparison(): array
    {
        $data = $this->mountedActions[0]['data'] ?? [];
        $matches = $data['matches'] ?? [];
        $choices = $data['choices'] ?? [];
        $key = serialize([$matches, $choices, $this->wordImportKey]);
        if (isset($this->revisionImportPlans[$key])) {
            return $this->revisionImportPlans[$key];
        }

        try {
            $document = FunctionalDocument::findOrFail($this->revisionImportDocument);

            return $this->revisionImportPlans[$key] = app(ImportWordRevision::class)->preview(
                auth()->user(), $document, $this->revisionImportSnapshot, $this->wordImportState(),
                $this->revisionImportComplete, $matches, $choices, $this->wordImportDeletionProtection,
            );
        } catch (ValidationException $exception) {
            return $this->revisionImportPlans[$key] = ['error' => $exception->getMessage()];
        }
    }

    private function importableDocuments(): Builder
    {
        $user = auth()->user();

        return app(AccessScope::class)->documents(FunctionalDocument::query(), $user)
            ->where(fn (Builder $query): Builder => $query
                ->whereHas('draft', fn (Builder $draft): Builder => $draft->where('status', 'draft'))
                ->when($user->can('revisions.create'), fn (Builder $documents): Builder => $documents->orWhereDoesntHave('draft')));
    }
}

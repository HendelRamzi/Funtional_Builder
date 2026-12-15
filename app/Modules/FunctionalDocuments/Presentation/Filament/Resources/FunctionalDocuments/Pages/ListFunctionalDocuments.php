<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\ImportFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\ReadFunctionalDocx;
use App\Modules\FunctionalDocuments\Application\WordImportRubricAliases;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnexpectedValueException;

class ListFunctionalDocuments extends ListRecords
{
    protected static string $resource = FunctionalDocumentResource::class;

    #[Locked]
    public string $wordImportJson = '';

    #[Locked]
    public array $wordImportWarnings = [];

    #[Locked]
    public array $wordImportLines = [];

    #[Locked]
    public array $wordImportCorrections = [];

    #[Locked]
    public array $wordImportSources = [];

    #[Locked]
    public array $wordImportTargets = [];

    #[Locked]
    public ?int $wordImportReviewCursor = null;

    #[Locked]
    public string $wordImportTemplate = '';

    #[Locked]
    public ?string $wordImportKey = null;

    #[Locked]
    public string $wordImportTitle = '';

    #[Locked]
    public array $wordImportErrors = [];

    protected ?array $wordImportMissingTypes = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importWord')->label('Importar')->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')->authorize(fn (): bool => FunctionalDocumentResource::canCreate())
                ->modalHeading('Importer un document Word')
                ->modalSubmitActionLabel('Analyser le document')
                ->schema([
                    FileUpload::make('document')->label('Document Word (.docx)')
                        ->required()->storeFiles(false)->previewable(false)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'])
                        ->rules(['extensions:docx'])
                        ->maxSize(ReadFunctionalDocx::MAX_KILOBYTES),
                    TextInput::make('template')->label('Modèle Word')
                        ->trim()->maxLength(100)
                        ->datalist(fn (): array => app(WordImportRubricAliases::class)->templates(auth()->id()))
                        ->helperText('Indiquez le même nom lors des prochains imports pour réutiliser vos alias de rubriques.'),
                ])->action(fn (array $data) => $this->previewWordImport($data['document'], $data['template'] ?? '')),
            CreateAction::make(),
        ];
    }

    public function wordImportPreviewAction(): Action
    {
        return Action::make('wordImportPreview')
            ->authorize(fn (): bool => FunctionalDocumentResource::canCreate() && $this->wordImportJson !== '')
            ->modalHeading('Vérifier l’import Word')
            ->modalIcon(Heroicon::OutlinedDocumentText)
            ->modalWidth(Width::SevenExtraLarge)
            ->modalContent(fn (): View => view('filament.pages.partials.word-import-preview', [
                'lines' => $this->wordImportLines,
                'sources' => $this->wordImportSources,
                'sections' => $this->wordImportState()['sections'],
                'sectionLabels' => DocumentSectionType::options(),
                'rubricDefinitions' => Rubric::query()->get(['id', 'label', 'definition'])->keyBy('id'),
                'selectedSource' => (int) (data_get($this->mountedActions, '0.data.source_line') ?? -1),
                'selectedTarget' => $this->selectedWordImportTarget(),
                'targets' => $this->wordImportTargets,
                'pending' => $this->pendingWordImportTargets(),
            ]))
            ->schema(fn (): array => $this->wordImportTargets === [] ? [] : [
                Group::make([
                    Select::make('source_line')->label('Titre ou bloc Word à associer')
                        ->options($this->wordImportSourceOptions(...))->searchable()->live()->required()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('destination', null);
                            $set('remember', false);
                        }),
                    Select::make('destination')->label('Destination dans le formulaire')
                        ->options(fn (Get $get): array => $this->wordImportDestinationOptions($get('source_line')))
                        ->searchable()->live()->required()
                        ->afterStateUpdated(fn () => $this->dispatch('word-import-reveal-destination')),
                    Toggle::make('remember')->label('Mémoriser ce titre comme alias')
                        ->helperText('Cet alias sera réutilisé dans la même section et pour ce modèle Word.')
                        ->visible(fn (Get $get): bool => $this->wordImportTemplate !== ''
                            && ($this->wordImportTargets[$get('source_line') ?? -1]['kind'] ?? null) === 'rubric'
                            && $get('destination') !== null && $get('destination') !== 'auto')->columnSpanFull(),
                ])->columns(['md' => 2])->visible(fn (): bool => $this->wordImportSourceOptions() !== []),
            ])
            ->modalSubmitAction(fn (Action $action): Action|false => $this->wordImportSourceOptions() === [] ? false : $action->color('gray')->outlined())
            ->extraModalFooterActions([
                Action::make('validateWordImport')->label('Valider')->color('primary')
                    ->action(function (): void {
                        $this->wordImportErrors = [];
                        $this->replaceMountedAction('wordImportCreate');
                    }),
            ])
            ->modalFooterActionsAlignment(Alignment::End)
            ->modalFooterActions(fn (Action $action): array => array_filter([
                ...$action->getExtraModalFooterActions(), $action->getModalSubmitAction(), $action->getModalCancelAction(),
            ]))
            ->modalSubmitActionLabel('Appliquer la correspondance')
            ->modalCancelActionLabel('Fermer')
            ->action(function (array $data, Action $action): void {
                $this->correctWordImportLine($data);
                $this->wordImportReviewCursor = (int) $data['source_line'];
                $this->getMountedActionSchema()?->fill([]);
                if ($data['destination'] !== 'auto') {
                    $this->dispatch('word-import-reveal-destination');
                }
                $action->halt();
            });
    }

    public function wordImportCreateAction(): Action
    {
        return Action::make('wordImportCreate')
            ->authorize(fn (): bool => FunctionalDocumentResource::canCreate() && $this->wordImportKey !== null)
            ->modalHeading('Créer le fonctionnel importé')
            ->modalSubmitActionLabel('Créer le fonctionnel')
            ->extraModalFooterActions([
                Action::make('backToWordReview')->label('Retour à l’aperçu')->color('gray')
                    ->action(fn () => $this->replaceMountedAction('wordImportPreview')),
            ])
            ->fillForm(fn (): array => ['title' => $this->wordImportTitle])
            ->modalContent(fn (): View => view('filament.pages.partials.word-import-errors', ['errors' => $this->wordImportErrors]))
            ->schema(fn (): array => [
                Group::make([
                    Select::make('project_id')->label('Projet')->required()->searchable()
                        ->options(fn (): array => $this->wordImportProjectOptions()),
                    TextInput::make('title')->label('Nom du fonctionnel')->required()->trim()->maxLength(255),
                ])->columns(['md' => 2]),
                ...$this->wordImportTypeFields(),
                Checkbox::make('accept_omissions')->label('Créer le brouillon avec le contenu affiché dans l’arbre.')
                    ->helperText('Les passages qui n’ont pas pu être associés resteront hors du brouillon.')
                    ->visible($this->wordImportHasOmissions(...))->accepted($this->wordImportHasOmissions(...)),
            ])
            ->action(function (array $data, Action $action): void {
                $this->wordImportErrors = [];
                if ($this->wordImportHasOmissions() && ! ($data['accept_omissions'] ?? false)) {
                    throw ValidationException::withMessages([
                        $this->getMountedActionSchema()->getStatePath().'.accept_omissions' => 'Confirmez le contenu à importer.',
                    ]);
                }

                try {
                    $document = app(ImportFunctionalDocument::class)->handle(
                        auth()->user(), (int) $data['project_id'], $data['title'],
                        $this->wordImportKey, $this->wordImportState(), $data['types'] ?? [],
                    );
                } catch (ValidationException $exception) {
                    $this->wordImportErrors = array_merge(...array_values($exception->errors()));
                    $action->halt();
                }

                Notification::make()->title('Fonctionnel importé')->success()->send();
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
            $fields[] = Select::make('types.'.$id)->label('Type d’équipement · '.$entry['tag'])
                ->options($entry['options'])->searchable()->required()
                ->helperText($entry['options'] === [] ? 'Aucun type compatible dans le catalogue.' : null);
        }

        return $fields;
    }

    private function wordImportState(): array
    {
        return json_decode($this->wordImportJson, true, flags: JSON_THROW_ON_ERROR);
    }

    private function wordImportHasOmissions(): bool
    {
        foreach ($this->wordImportWarnings as $warning) {
            if (! str_ends_with($warning, '— Type d’équipement à confirmer.')) {
                return true;
            }
        }

        return false;
    }

    private function selectedWordImportTarget(): ?array
    {
        $data = $this->mountedActions[0]['data'] ?? [];
        $selected = $data['source_line'] ?? null;
        $source = $selected ?? $this->wordImportReviewCursor ?? -1;
        $target = $this->wordImportTargets[$source] ?? null;
        $destination = $selected === null ? ($this->wordImportCorrections[$source] ?? null) : ($data['destination'] ?? null);
        if ($target === null || ! isset($target['options'][$destination])) {
            return null;
        }

        return [
            'section' => $target['section'], 'tag' => $target['tag'], 'equipment' => $target['equipment'] ?? null,
            'rubric' => $target['kind'] === 'rubric' ? (int) $destination : $target['rubric'],
            'group' => $target['kind'] === 'group' ? $destination : null,
        ];
    }

    private function pendingWordImportTargets(): array
    {
        return array_diff_key($this->wordImportTargets, $this->wordImportCorrections);
    }

    private function wordImportSourceOptions(): array
    {
        $options = [];
        $targets = $this->pendingWordImportTargets();
        $selected = data_get($this->mountedActions, '0.data.source_line');
        if ($selected !== null && isset($this->wordImportTargets[$selected], $this->wordImportCorrections[$selected])) {
            $targets[$selected] = $this->wordImportTargets[$selected];
        }
        ksort($targets, SORT_NUMERIC);
        foreach (array_keys($targets) as $index) {
            $options[$index] = ($index + 1).' — '.Str::limit($this->wordImportLines[$index]['text'], 120);
        }

        return $options;
    }

    private function wordImportDestinationOptions(int|string|null $source): array
    {
        $options = $this->wordImportTargets[$source ?? -1]['options'] ?? [];
        if (isset($this->wordImportCorrections[$source ?? -1])) {
            $options['auto'] = 'Rétablir le classement automatique';
        }

        return $options;
    }

    public function selectWordImportLine(int $source): void
    {
        abort_unless(FunctionalDocumentResource::canCreate(), 403);
        if ($this->getMountedAction()?->getName() === 'wordImportPreview' && isset($this->wordImportTargets[$source])) {
            $this->wordImportReviewCursor = $source;
            $this->getMountedActionSchema()?->fill([
                'source_line' => (string) $source,
                'destination' => $this->wordImportCorrections[$source] ?? null,
            ]);
            if (isset($this->wordImportCorrections[$source])) {
                $this->dispatch('word-import-reveal-destination');
            }
        }
    }

    public function nextWordImportReviewLine(): void
    {
        abort_unless(FunctionalDocumentResource::canCreate(), 403);
        if ($this->getMountedAction()?->getName() !== 'wordImportPreview' || ($pending = $this->pendingWordImportTargets()) === []) {
            return;
        }

        ksort($pending, SORT_NUMERIC);
        $cursor = (int) (data_get($this->mountedActions, '0.data.source_line') ?? $this->wordImportReviewCursor ?? -1);
        $next = array_key_first(array_filter($pending, fn (int $index): bool => $index > $cursor, ARRAY_FILTER_USE_KEY)) ?? array_key_first($pending);
        $this->selectWordImportLine($next);
        $this->dispatch('word-import-review-line', line: $next);
    }

    private function correctWordImportLine(array $data): void
    {
        abort_unless(FunctionalDocumentResource::canCreate(), 403);
        $source = (int) $data['source_line'];
        $destination = $data['destination'];
        $path = $this->getMountedActionSchema()?->getStatePath();
        $options = $this->wordImportDestinationOptions($source);
        if (! isset($this->wordImportSourceOptions()[$source], $options[$destination])) {
            throw ValidationException::withMessages([$path.'.destination' => 'Choisissez une ligne et une destination disponibles.']);
        }

        $target = $this->wordImportTargets[$source];
        $remember = (bool) ($data['remember'] ?? false);
        if ($remember && ($this->wordImportTemplate === '' || $target['kind'] !== 'rubric' || $destination === 'auto')) {
            throw ValidationException::withMessages([$path.'.remember' => 'Seul un titre de rubrique peut être mémorisé comme alias pour un modèle Word.']);
        }

        $corrections = $this->wordImportCorrections;
        if ($destination === 'auto') {
            unset($corrections[$source]);
        } else {
            $corrections[$source] = (string) $destination;
        }

        $rules = app(WordImportRubricAliases::class);
        try {
            $result = app(PreviewFunctionalWordImport::class)->review(
                $this->wordImportLines, $corrections, $rules->forTemplate(auth()->id(), $this->wordImportTemplate),
            );
            $this->applyWordImportReview($result);
        } catch (InvalidArgumentException|UnexpectedValueException $exception) {
            throw ValidationException::withMessages([$path.'.destination' => $exception->getMessage()]);
        }

        $this->wordImportCorrections = $corrections;
        if ($remember) {
            $rules->remember(auth()->id(), $this->wordImportTemplate, $target['section'], $target['title'], (int) $destination);
        }
    }

    private function applyWordImportReview(array $result): void
    {
        $json = json_encode($result['state'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > 512 * 1024) {
            throw new UnexpectedValueException('Le JSON est trop volumineux pour cet aperçu.');
        }

        $this->wordImportJson = $json;
        $this->wordImportMissingTypes = null;
        $this->wordImportSources = $result['sources'];
        $this->wordImportTargets = array_filter($result['targets'], fn (array $target): bool => $target['options'] !== []);
        $this->wordImportWarnings = array_slice($result['warnings'], 0, 100);
        if (count($result['warnings']) > 100) {
            $this->wordImportWarnings[] = 'Seuls les 100 premiers avertissements sont affichés.';
        }
    }

    private function previewWordImport(mixed $upload, string $template): void
    {
        $this->wordImportJson = '';
        $this->wordImportKey = null;
        $this->wordImportErrors = [];
        $this->wordImportReviewCursor = null;
        $this->wordImportLines = $this->wordImportCorrections = $this->wordImportWarnings = [];
        $this->wordImportTemplate = trim($template);
        $file = tmpfile();
        $source = null;

        try {
            $source = $upload instanceof TemporaryUploadedFile ? $upload->readStream() : null;
            if (! is_resource($file) || ! is_resource($source)) {
                throw new UnexpectedValueException('Le fichier temporaire n’a pas pu être lu.');
            }
            $limit = ReadFunctionalDocx::MAX_KILOBYTES * 1024;
            $bytes = stream_copy_to_stream($source, $file, $limit + 1);
            if ($bytes === false || $bytes > $limit) {
                throw new UnexpectedValueException('Le document dépasse la taille maximale autorisée.');
            }

            $import = app(PreviewFunctionalWordImport::class);
            $lines = $import->read(stream_get_meta_data($file)['uri']);
            if (strlen(json_encode($lines, JSON_THROW_ON_ERROR)) > 512 * 1024) {
                throw new UnexpectedValueException('Le texte Word est trop volumineux pour cet aperçu.');
            }
            $this->applyWordImportReview($import->review(
                $lines, aliases: app(WordImportRubricAliases::class)->forTemplate(auth()->id(), $this->wordImportTemplate),
            ));
            $this->wordImportLines = $lines;
            $this->wordImportTitle = Str::limit(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 255, '');
            $this->wordImportKey = (string) Str::uuid();
        } catch (UnexpectedValueException $exception) {
            $path = $this->getMountedActionSchema()?->getStatePath();

            throw ValidationException::withMessages([$path.'.document' => $exception->getMessage()]);
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($file)) {
                fclose($file);
            }
        }

        $this->replaceMountedAction('wordImportPreview');
    }
}

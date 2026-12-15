<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\ReadFunctionalDocx;
use App\Modules\FunctionalDocuments\Application\WordImportRules;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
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
    public array $wordImportContexts = [];

    #[Locked]
    public string $wordImportTemplate = '';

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
                        ->datalist(fn (): array => app(WordImportRules::class)->templates(auth()->id()))
                        ->helperText('Indiquez le même nom lors des prochains imports pour réutiliser vos règles de classement.'),
                ])->action(fn (array $data) => $this->previewWordImport($data['document'], $data['template'] ?? '')),
            CreateAction::make(),
        ];
    }

    public function wordImportPreviewAction(): Action
    {
        return Action::make('wordImportPreview')
            ->authorize(fn (): bool => FunctionalDocumentResource::canCreate() && $this->wordImportJson !== '')
            ->modalHeading('Vérifier l’import Word')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalContent(fn (): View => view('filament.pages.partials.word-import-preview', [
                'json' => $this->wordImportJson,
                'warnings' => $this->wordImportWarnings,
                'lines' => $this->wordImportLines,
                'sources' => $this->wordImportSources,
                'sections' => json_decode($this->wordImportJson, true, flags: JSON_THROW_ON_ERROR)['sections'],
                'sectionLabels' => DocumentSectionType::options(),
                'rubricDefinitions' => Rubric::query()->get(['id', 'label', 'definition'])->keyBy('id'),
                'selectedSource' => (int) (data_get($this->mountedActions, '0.data.source_line') ?? -1),
                'template' => $this->wordImportTemplate,
                'canCorrect' => $this->wordImportTargets !== [],
            ]))
            ->schema(fn (): array => $this->wordImportTargets === [] ? [] : [
                Select::make('source_line')->label('Ligne Word à reclasser')
                    ->options($this->wordImportSourceOptions(...))->searchable()->live()->required()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('destination', null);
                        $set('remember', false);
                    }),
                Select::make('destination')->label('Rubrique et groupe de destination')
                    ->options(fn (Get $get): array => $this->wordImportDestinationOptions($get('source_line')))
                    ->searchable()->required(),
                Toggle::make('remember')->label('Mémoriser pour ce modèle Word')
                    ->helperText('La règle s’appliquera dans le même contexte de section, de rubrique et de style.')
                    ->visible(fn (Get $get): bool => $this->wordImportTemplate !== ''
                        && isset($this->wordImportContexts[$get('source_line') ?? -1])),
            ])
            ->modalSubmitAction(fn (Action $action): Action|false => $this->wordImportTargets === [] ? false : $action)
            ->modalSubmitActionLabel('Reclasser la ligne')
            ->modalCancelActionLabel('Fermer')
            ->action(function (array $data, Action $action): void {
                $this->correctWordImportLine($data);
                $this->getMountedActionSchema()?->fill();
                $action->halt();
            });
    }

    private function wordImportSourceOptions(): array
    {
        $options = [];
        foreach ($this->wordImportSources as $index => $kind) {
            if (! in_array($kind, ['section', 'rubric', 'metadata', 'group'], true)) {
                $options[$index] = ($index + 1).' — '.Str::limit($this->wordImportLines[$index]['text'], 120);
            }
        }

        return $options;
    }

    private function wordImportDestinationOptions(int|string|null $source): array
    {
        $options = array_map(fn (array $target): string => $target['label'], $this->wordImportTargets);
        if (isset($this->wordImportCorrections[$source ?? -1])) {
            $options['auto'] = 'Rétablir le classement automatique';
        }

        return $options;
    }

    public function selectWordImportLine(int $source): void
    {
        abort_unless(FunctionalDocumentResource::canCreate(), 403);
        if ($this->getMountedAction()?->getName() === 'wordImportPreview' && isset($this->wordImportSourceOptions()[$source])) {
            $this->getMountedActionSchema()?->fill(['source_line' => (string) $source]);
        }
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

        $context = $this->wordImportContexts[$source] ?? null;
        $target = $this->wordImportTargets[$destination] ?? null;
        $remember = (bool) ($data['remember'] ?? false);
        if ($remember && ($this->wordImportTemplate === '' || $context === null || $target === null || $target['rubric_line'] !== $context['rubric_line'])) {
            throw ValidationException::withMessages([$path.'.remember' => 'Une règle mémorisée doit conserver la ligne dans sa rubrique de contexte.']);
        }

        $corrections = $this->wordImportCorrections;
        if ($destination === 'auto') {
            unset($corrections[$source]);
        } else {
            $corrections[$source] = $destination;
        }

        $rules = app(WordImportRules::class);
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
            $rules->remember(auth()->id(), $this->wordImportTemplate, $context['hash'], $target['group']);
        }
    }

    private function applyWordImportReview(array $result): void
    {
        $json = json_encode($result['state'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > 512 * 1024) {
            throw new UnexpectedValueException('Le JSON est trop volumineux pour cet aperçu.');
        }

        $this->wordImportJson = $json;
        $this->wordImportSources = $result['sources'];
        $this->wordImportTargets = array_map(
            fn (array $target): array => array_intersect_key($target, array_flip(['label', 'group', 'rubric_line'])),
            $result['targets'],
        );
        $this->wordImportContexts = $result['contexts'];
        $this->wordImportWarnings = array_slice($result['warnings'], 0, 100);
        if (count($result['warnings']) > 100) {
            $this->wordImportWarnings[] = 'Seuls les 100 premiers avertissements sont affichés.';
        }
    }

    private function previewWordImport(mixed $upload, string $template): void
    {
        $this->wordImportJson = '';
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
                $lines, rules: app(WordImportRules::class)->forTemplate(auth()->id(), $this->wordImportTemplate),
            ));
            $this->wordImportLines = $lines;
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

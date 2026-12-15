<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\ReadFunctionalDocx;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importWord')->label('Importar')->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')->authorize(fn (): bool => FunctionalDocumentResource::canCreate())
                ->modalHeading('Importer un document Word')
                ->modalSubmitActionLabel('Afficher le JSON')
                ->schema([
                    FileUpload::make('document')->label('Document Word (.docx)')
                        ->required()->storeFiles(false)->previewable(false)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'])
                        ->rules(['extensions:docx'])
                        ->maxSize(ReadFunctionalDocx::MAX_KILOBYTES),
                ])->action(fn (array $data) => $this->previewWordImport($data['document'])),
            CreateAction::make(),
        ];
    }

    public function wordImportPreviewAction(): Action
    {
        return Action::make('wordImportPreview')
            ->authorize(fn (): bool => FunctionalDocumentResource::canCreate() && $this->wordImportJson !== '')
            ->modalHeading('Aperçu JSON du document Word')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalContent(fn (): View => view('filament.pages.partials.word-import-preview', [
                'json' => $this->wordImportJson,
                'warnings' => $this->wordImportWarnings,
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Fermer');
    }

    private function previewWordImport(mixed $upload): void
    {
        $this->wordImportJson = '';
        $this->wordImportWarnings = [];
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

            $result = app(PreviewFunctionalWordImport::class)->handle(stream_get_meta_data($file)['uri']);
            $json = json_encode($result['state'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($json) > 512 * 1024) {
                throw new UnexpectedValueException('Le JSON est trop volumineux pour cet aperçu.');
            }
            $this->wordImportJson = $json;
            $this->wordImportWarnings = array_slice($result['warnings'], 0, 100);
            if (count($result['warnings']) > 100) {
                $this->wordImportWarnings[] = 'Seuls les 100 premiers avertissements sont affichés.';
            }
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

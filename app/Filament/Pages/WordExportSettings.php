<?php

namespace App\Filament\Pages;

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Application\ReadFunctionalDocx;
use App\Modules\Projects\Application\SaveProjectWordTemplate;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnexpectedValueException;

class WordExportSettings extends Settings implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'settings/word-export';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.word-export-settings';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->can(AccessPermission::PanelAccess->value)
            && ($user->isSuperAdmin() || ($user->can(AccessPermission::ProjectsUpdate->value) && $user->hasRole(ApplicationRole::ProjectManager->value)));
    }

    public function getTitle(): string|Htmlable
    {
        return __('Export Word');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Project::query()->with('currentWordTemplate')
                ->when(! auth()->user()->isSuperAdmin(), fn (Builder $query) => $query->where('project_manager_id', auth()->id())))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Projet'))->searchable(),
                TextColumn::make('code')->label(__('Code')),
                TextColumn::make('currentWordTemplate.name')->label(__('Modèle Word'))->placeholder(__('Aucun modèle')),
                TextColumn::make('currentWordTemplate.version')->label(__('Version'))->placeholder('—'),
            ])
            ->recordActions([
                Action::make('uploadWordTemplate')
                    ->label(__('Enregistrer un modèle Word'))
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->authorize(fn (Project $record): bool => auth()->user()->can('update', $record))
                    ->fillForm(fn (Project $record): array => [
                        'client_name' => $record->currentWordTemplate?->client_name,
                        'reference' => $record->currentWordTemplate?->reference,
                    ])
                    ->schema([
                        FileUpload::make('template')->label(__('Modèle Word (.docx)'))
                            ->required()->storeFiles(false)->previewable(false)->rules(['extensions:docx'])
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'])
                            ->maxSize(ReadFunctionalDocx::MAX_KILOBYTES),
                        TextInput::make('client_name')->label(__('Nom du client'))->trim()->maxLength(255),
                        TextInput::make('reference')->label(__('Référence du document'))->trim()->maxLength(255),
                    ])
                    ->action(function (Project $record, array $data, Action $action): void {
                        try {
                            if (! ($data['template'] ?? null) instanceof TemporaryUploadedFile) {
                                throw new UnexpectedValueException(__('Sélectionnez un document Word .docx valide.'));
                            }
                            app(SaveProjectWordTemplate::class)->save($record, auth()->user(), $data['template'], $data['client_name'] ?? null, $data['reference'] ?? null);
                        } catch (UnexpectedValueException $error) {
                            throw ValidationException::withMessages([
                                $this->getMountedActionSchema()->getStatePath().'.template' => $error->getMessage(),
                            ]);
                        }
                        $action->success();
                    })
                    ->successNotificationTitle(__('Modèle Word enregistré')),
            ]);
    }
}

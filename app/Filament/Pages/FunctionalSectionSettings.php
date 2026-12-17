<?php

namespace App\Filament\Pages;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class FunctionalSectionSettings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'settings/functionales/sections';

    protected static bool $shouldRegisterNavigation = false;

    protected ?string $subheading = 'Gérez les sections proposées dans les documents fonctionnels.';

    protected string $view = 'filament.pages.functional-section-settings';

    public static function canAccess(): bool
    {
        return Settings::canManageCatalogue();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label(__('Retour aux paramètres'))->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')->outlined()->url(FunctionalSettings::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(DocumentSectionType::query())
            ->defaultSort('id')
            ->columns([TextColumn::make('label')->label(__('Nom de la section'))->searchable()])
            ->recordTitleAttribute('label')
            ->emptyStateHeading(__('Aucune section dans le catalogue'))
            ->filters([TrashedFilter::make()
                ->label(__('Sections retirées'))
                ->placeholder(__('Sections actives'))
                ->trueLabel(__('Toutes les sections'))
                ->falseLabel('Sections retirées uniquement')])
            ->headerActions([
                CreateAction::make()
                    ->label(__('Ajouter une section'))
                    ->authorize(static::canAccess(...))
                    ->schema([$this->sectionNameField()]),
            ])
            ->recordActions([
                EditAction::make()
                    ->authorize(static::canAccess(...))
                    ->hidden(fn (DocumentSectionType $record): bool => $record->trashed())
                    ->schema([$this->sectionNameField()]),
                DeleteAction::make()
                    ->authorize(static::canAccess(...))
                    ->label(__('Retirer'))
                    ->modalHeading(__('Retirer cette section du catalogue ?'))
                    ->modalDescription(__('Elle restera visible dans les documents qui la contiennent déjà.'))
                    ->modalSubmitActionLabel(__('Retirer la section'))
                    ->successNotificationTitle(__('Section retirée du catalogue')),
                RestoreAction::make()->authorize(static::canAccess(...)),
            ]);
    }

    private function sectionNameField(): TextInput
    {
        return TextInput::make('label')
            ->label(__('Nom'))
            ->required()
            ->trim()
            ->maxLength(255)
            ->unique(table: DocumentSectionType::class, ignoreRecord: true);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Modifier les sections');
    }
}

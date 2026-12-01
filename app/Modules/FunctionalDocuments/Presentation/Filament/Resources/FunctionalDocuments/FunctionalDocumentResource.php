<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Navigation métier : les blocs internes restent dans le constructeur. */
class FunctionalDocumentResource extends Resource
{
    protected static ?string $model = FunctionalDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'fonctionnel';

    protected static ?string $pluralModelLabel = 'Fonctionnels';

    protected static string|UnitEnum|null $navigationGroup = 'Documentation';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Select::make('project_id')->label('Projet')->relationship('project', 'name')->searchable()->preload()->required()->disabled(fn (string $operation): bool => $operation !== 'create')->dehydrated(fn (string $operation): bool => $operation === 'create'), TextInput::make('title')->label('Titre')->required()->maxLength(255)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')->label('Titre')->searchable()->sortable(), TextColumn::make('project.name')->label('Projet')->searchable(), TextColumn::make('updated_at')->label('Modifié le')->dateTime()->sortable()])->filters([SelectFilter::make('project_id')->label('Projet')->relationship('project', 'name')])->recordActions([Action::make('compose')->label('Construire')->icon(Heroicon::PencilSquare)->url(fn (FunctionalDocument $record): string => static::getUrl('compose', ['record' => $record])), EditAction::make()->label('Métadonnées')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFunctionalDocuments::route('/'), 'create' => Pages\CreateFunctionalDocument::route('/create'), 'edit' => Pages\EditFunctionalDocument::route('/{record}/edit'), 'compose' => Pages\ComposeFunctionalDocument::route('/{record}/compose')];
    }
}

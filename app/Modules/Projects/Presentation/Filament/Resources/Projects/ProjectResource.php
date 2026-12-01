<?php

namespace App\Modules\Projects\Presentation\Filament\Resources\Projects;

use App\Modules\Projects\Infrastructure\Eloquent\Project;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Navigation métier : les blocs internes restent dans le constructeur. */
class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'projet';

    protected static ?string $pluralModelLabel = 'Projets';

    protected static string|UnitEnum|null $navigationGroup = 'Documentation';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([TextInput::make('name')->label('Nom')->required()->maxLength(255), TextInput::make('code')->label('Code projet')->required()->maxLength(100)]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Nom')->searchable()->sortable(), TextColumn::make('code')->label('Code projet')->searchable()])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProjects::route('/'), 'create' => Pages\CreateProject::route('/create'), 'edit' => Pages\EditProject::route('/{record}/edit')];
    }
}

<?php

namespace App\Modules\Projects\Presentation\Filament\Resources\Projects;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\Projects\Application\StartProduction;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
        return $schema->components([TextInput::make('name')->label('Nom')->required()->maxLength(255), TextInput::make('code')->label('Code projet')->required()->maxLength(100), Select::make('project_manager_id')->label('Chef de projet')->relationship('manager', 'name', modifyQueryUsing: fn (Builder $query) => $query->role(ApplicationRole::ProjectManager->value)->where('is_active', true))->searchable()->preload()->required()->disabled(fn (): bool => ! auth()->user()->isSuperAdmin())]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Nom')->searchable()->sortable(), TextColumn::make('code')->label('Code projet')->searchable(), TextColumn::make('lifecycle')->label('Phase')->badge()->formatStateUsing(fn (string $state): string => $state === 'production' ? 'Production' : 'Développement')])->recordActions([EditAction::make(), Action::make('production')->label('Passer en production')->icon(Heroicon::RocketLaunch)->requiresConfirmation()->modalDescription('Tous les fonctionnels seront publiés en révision 0, y compris les brouillons en cours.')->visible(fn (Project $record): bool => $record->lifecycle === 'development' && auth()->user()->can('startProduction', $record))->action(function (Project $record): void {
            app(StartProduction::class)->handle($record, auth()->user());
            Notification::make()->title('Projet passé en production')->success()->send();
        })]);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->projects(parent::getEloquentQuery(), auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProjects::route('/'), 'create' => Pages\CreateProject::route('/create'), 'edit' => Pages\EditProject::route('/{record}/edit')];
    }
}

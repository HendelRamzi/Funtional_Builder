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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([TextInput::make('name')->label(__('Nom'))->required()->maxLength(255), TextInput::make('code')->label(__('Code projet'))->required()->maxLength(100), Select::make('project_manager_id')->label(__('Chef de projet'))->relationship('manager', 'name', modifyQueryUsing: fn (Builder $query) => $query->role(ApplicationRole::ProjectManager->value)->where('is_active', true))->searchable()->preload()->required()->disabled(fn (): bool => ! auth()->user()->isSuperAdmin())]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label(__('Nom'))->searchable()->sortable(), TextColumn::make('code')->label(__('Code projet'))->searchable(), TextColumn::make('lifecycle')->label(__('Phase'))->badge()->formatStateUsing(fn (string $state): string => $state === 'production' ? __('Production') : __('Développement'))])->recordActions([EditAction::make(), Action::make('production')->label(__('Passer en production'))->icon(Heroicon::RocketLaunch)->requiresConfirmation()->modalDescription(__('Tous les fonctionnels seront publiés en révision 0, y compris les brouillons en cours.'))->visible(fn (Project $record): bool => $record->lifecycle === 'development' && auth()->user()->can('startProduction', $record))->action(function (Project $record): void {
            app(StartProduction::class)->handle($record, auth()->user());
            Notification::make()->title(__('Projet passé en production'))->success()->send();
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

    public static function getModelLabel(): string
    {
        return __('projet');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Projets');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Documentation');
    }
}

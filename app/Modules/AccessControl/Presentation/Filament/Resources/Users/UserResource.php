<?php

namespace App\Modules\AccessControl\Presentation\Filament\Resources\Users;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

/** Administration des comptes ; seuls les administrateurs choisissent les roles. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->users(parent::getEloquentQuery(), auth()->user())->with('roles');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make(__('Compte'))->schema([
            TextInput::make('name')->label(__('Nom'))->required()->maxLength(255),
            TextInput::make('email')->label(__('Adresse e-mail'))->email()->required()->maxLength(255),
            TextInput::make('password')->label(__('Mot de passe'))->password()->revealable()->minLength(8)->required(fn (string $operation): bool => $operation === 'create')->dehydrated(fn (?string $state): bool => filled($state)),
            Select::make('role_names')->label(__('Rôles'))->multiple()->options(fn (): array => Role::where('guard_name', 'web')->orderBy('name')
                ->pluck('name', 'name')->map(fn (string $role): string => __($role))->all())
                ->default([ApplicationRole::Engineer->value])->required()->visible(fn (): bool => auth()->user()->isSuperAdmin()),
            Toggle::make('is_active')->label(__('Compte actif'))->default(true)->visible(fn (): bool => auth()->user()->isSuperAdmin()),
        ])->columns(2)->columnSpanFull()]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label(__('Nom'))->searchable()->sortable(), TextColumn::make('email')->label(__('E-mail'))->searchable(), TextColumn::make('roles.name')->label(__('Rôles'))->formatStateUsing(fn (string $state): string => __($state))->badge(), IconColumn::make('is_active')->label(__('Actif'))->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/'), 'create' => Pages\CreateUser::route('/create'), 'edit' => Pages\EditUser::route('/{record}/edit')];
    }

    public static function getModelLabel(): string
    {
        return __('utilisateur');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Utilisateurs');
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('Administration');
    }
}

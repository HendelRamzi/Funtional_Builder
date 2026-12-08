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

    protected static ?string $modelLabel = 'utilisateur';

    protected static ?string $pluralModelLabel = 'Utilisateurs';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->users(parent::getEloquentQuery(), auth()->user())->with('roles');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Compte')->schema([
            TextInput::make('name')->label('Nom')->required()->maxLength(255),
            TextInput::make('email')->label('Adresse e-mail')->email()->required()->maxLength(255),
            TextInput::make('password')->label('Mot de passe')->password()->revealable()->minLength(8)->required(fn (string $operation): bool => $operation === 'create')->dehydrated(fn (?string $state): bool => filled($state)),
            Select::make('role_names')->label('Rôles')->multiple()->options(fn (): array => Role::where('guard_name', 'web')->orderBy('name')->pluck('name', 'name')->all())->default([ApplicationRole::Engineer->value])->required()->visible(fn (): bool => auth()->user()->isSuperAdmin()),
            Toggle::make('is_active')->label('Compte actif')->default(true)->visible(fn (): bool => auth()->user()->isSuperAdmin()),
        ])->columns(2)->columnSpanFull()]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->searchable()->sortable(), TextColumn::make('email')->label('E-mail')->searchable(), TextColumn::make('roles.name')->label('Rôles')->badge(), IconColumn::make('is_active')->label('Actif')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/'), 'create' => Pages\CreateUser::route('/create'), 'edit' => Pages\EditUser::route('/{record}/edit')];
    }
}

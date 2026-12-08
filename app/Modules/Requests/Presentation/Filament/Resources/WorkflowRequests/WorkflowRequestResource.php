<?php

namespace App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Les requetes naissent des actions metier, jamais d'un CRUD libre. */
class WorkflowRequestResource extends Resource
{
    protected static ?string $model = WorkflowRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $modelLabel = 'requête';

    protected static ?string $pluralModelLabel = 'Requêtes';

    protected static string|\UnitEnum|null $navigationGroup = 'Documentation';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->where('status', 'pending')->count();
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('submitted_at', 'desc')->columns([
            TextColumn::make('payload.type_label')->label('Type')->placeholder(fn (WorkflowRequest $record): string => $record->type),
            TextColumn::make('payload.subject_label')->label('Objet')->placeholder(fn (WorkflowRequest $record): string => $record->subject_type.' #'.$record->subject_id),
            TextColumn::make('requester.name')->label('Demandeur'),
            TextColumn::make('assignee.name')->label('Destinataire')->placeholder('Non affectée'),
            TextColumn::make('status')->label('État')->badge()->formatStateUsing(fn (string $state): string => ['pending' => 'En attente', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'cancelled' => 'Retirée'][$state] ?? $state)->color(fn (string $state): string => match ($state) {
                'approved' => 'success','rejected' => 'danger','pending' => 'warning',default => 'gray'
            }),
            TextColumn::make('submitted_at')->label('Envoyée le')->dateTime()->sortable(),
        ])->filters([SelectFilter::make('status')->label('État')->options(['pending' => 'En attente', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'cancelled' => 'Retirée'])])->recordActions([ViewAction::make()->label('Examiner')]);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->requests(parent::getEloquentQuery(), auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkflowRequests::route('/'), 'view' => Pages\ViewWorkflowRequest::route('/{record}')];
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Application\AssignDocumentEngineers;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
        return $schema->components([Select::make('project_id')->label('Projet')->relationship('project', 'name', modifyQueryUsing: fn (Builder $query) => app(AccessScope::class)->projects($query, auth()->user()))->searchable()->preload()->required()->disabled(fn (string $operation): bool => $operation !== 'create')->dehydrated(fn (string $operation): bool => $operation === 'create'), TextInput::make('title')->label('Titre')->required()->maxLength(255)]);
    }

    public static function table(Table $table): Table
    {
        $composeUrl = fn (FunctionalDocument $record): string => static::getUrl($record->draft !== null || $record->current_published_revision_id !== null ? 'compose' : 'edit', ['record' => $record]);

        return $table
            ->columns([
                TextColumn::make('title')->label('Titre')->searchable()->sortable(),
                TextColumn::make('project.name')->label('Projet')->searchable(),
                TextColumn::make('currentPublishedRevision.label')->label('Révision publiée')->placeholder('Aucune'),
                TextColumn::make('draft.label')->label('En cours')->placeholder('Aucune'),
                TextColumn::make('updated_at')->label('Modifié le')->dateTime()->sortable(),
            ])
            ->filters([SelectFilter::make('project_id')->label('Projet')->relationship('project', 'name')])
            ->recordUrl($composeUrl)
            ->recordActions([
                ActionGroup::make([
                    Action::make('compose')->label('Construire')->icon(Heroicon::PencilSquare)->url($composeUrl),
                    EditAction::make()->label('Métadonnées'),
                    DeleteAction::make()
                        ->modalDescription('Suppression définitive du fonctionnel, de toutes ses révisions, de leur contenu et de leurs commentaires.')
                        ->using(fn (FunctionalDocument $record): bool => app(DeleteDocument::class)->handle($record, auth()->user())),
                    Action::make('assignEngineers')->label('Affecter les ingénieurs')->icon(Heroicon::UserGroup)
                        ->visible(fn (FunctionalDocument $record): bool => auth()->user()->can('assignEngineers', $record))
                        ->schema([
                            Select::make('engineers')->label('Ingénieurs')->multiple()
                                ->options(fn (): array => User::role(ApplicationRole::Engineer->value)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->preload(),
                        ])
                        ->fillForm(fn (FunctionalDocument $record): array => ['engineers' => $record->engineers()->pluck('users.id')->all()])
                        ->action(fn (FunctionalDocument $record, array $data) => app(AssignDocumentEngineers::class)->handle($record, auth()->user(), $data['engineers'] ?? [])),
                ])->label('Actions')->icon(Heroicon::EllipsisVertical)->iconButton(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->documents(parent::getEloquentQuery(), auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFunctionalDocuments::route('/'), 'create' => Pages\CreateFunctionalDocument::route('/create'), 'edit' => Pages\EditFunctionalDocument::route('/{record}/edit'), 'compose' => Pages\ComposeFunctionalDocument::route('/{record}/compose')];
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Application\AssignDocumentEngineers;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\DocumentTableFilters;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use UnitEnum;

/** Navigation métier : les blocs internes restent dans le constructeur. */
class FunctionalDocumentResource extends Resource
{
    private const string LAST_ACTIVITY = 'COALESCE((
        SELECT MAX(document_revisions.updated_at)
        FROM document_revisions
        WHERE document_revisions.functional_document_id = functional_documents.id
          AND document_revisions.updated_at > functional_documents.updated_at
    ), functional_documents.updated_at)';

    protected static ?string $model = FunctionalDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('project_id')->label(__('Projet'))
                ->options(function (?FunctionalDocument $record): array {
                    $user = auth()->user();
                    if ($record && ! $user->can('move', $record)) {
                        return [$record->project_id => $record->project->name];
                    }

                    return app(AccessScope::class)->projects(Project::query(), $user)
                        ->when(! $user->isSuperAdmin(), fn (Builder $query): Builder => $query->where('project_manager_id', $user->id))
                        ->orderBy('name')->pluck('name', 'id')->all();
                })
                ->searchable()->preload()->required()
                ->disabled(fn (?FunctionalDocument $record): bool => $record !== null && ! auth()->user()->can('move', $record)),
            TextInput::make('title')->label(__('Titre'))->required()->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        $composeUrl = fn (FunctionalDocument $record): string => static::getUrl($record->draft !== null || $record->current_published_revision_id !== null ? 'compose' : 'edit', ['record' => $record]);

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->select('functional_documents.*')->selectRaw(self::LAST_ACTIVITY.' as last_activity_at'))
            ->columns([
                TextColumn::make('title')->label(__('Titre'))->searchable(query: fn (Builder $query, string $search): Builder => $query
                    ->whereLike('functional_documents.title', '%'.$search.'%')
                    ->orWhere(fn (Builder $query): Builder => DocumentTableFilters::displayedRevision($query,
                        fn (Builder $revision): Builder => DocumentTableFilters::equipmentSearch($revision, '%'.mb_strtolower($search).'%'))))->sortable(),
                TextColumn::make('project.name')->label(__('Projet'))->searchable(['name', 'code']),
                TextColumn::make('currentPublishedRevision.label')->label(__('Révision publiée'))->placeholder(__('Aucune')),
                TextColumn::make('draft.label')->label(__('En cours'))->placeholder(__('Aucune')),
                TextColumn::make('last_activity_at')->label(__('Modifié le'))->dateTime()->sortable(),
            ])
            ->searchPlaceholder(__('Titre, projet ou équipement'))
            ->filters(static::documentFilters(), layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::TwoExtraLarge)->filtersFormColumns(2)
            ->recordUrl($composeUrl)
            ->recordActions([
                ActionGroup::make([
                    Action::make('compose')->label(__('Construire'))->icon(Heroicon::PencilSquare)->url($composeUrl),
                    EditAction::make()->label(__('Métadonnées')),
                    DeleteAction::make()
                        ->modalDescription(__('Suppression définitive du fonctionnel, de toutes ses révisions, de leur contenu et de leurs commentaires.'))
                        ->using(fn (FunctionalDocument $record): bool => app(DeleteDocument::class)->handle($record, auth()->user())),
                    Action::make('assignEngineers')->label(__('Affecter les ingénieurs'))->icon(Heroicon::UserGroup)
                        ->visible(fn (FunctionalDocument $record): bool => auth()->user()->can('assignEngineers', $record))
                        ->schema([
                            Select::make('engineers')->label(__('Ingénieurs'))->multiple()
                                ->options(fn (): array => User::role(ApplicationRole::Engineer->value)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()->preload(),
                        ])
                        ->fillForm(fn (FunctionalDocument $record): array => ['engineers' => $record->engineers()->pluck('users.id')->all()])
                        ->action(fn (FunctionalDocument $record, array $data) => app(AssignDocumentEngineers::class)->handle($record, auth()->user(), $data['engineers'] ?? [])),
                ])->label(__('Actions'))->icon(Heroicon::EllipsisVertical)->iconButton(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->documents(parent::getEloquentQuery(), auth()->user());
    }

    private static function documentFilters(): array
    {
        return [
            DocumentTableFilters::project('project'),
            SelectFilter::make('document_state')->label(__('État du document'))->options([
                'empty' => __('Sans révision'), 'draft' => __('Brouillon en cours'),
                'submitted' => __('En attente de publication'), 'published' => __('Publié sans révision en cours'),
            ])->query(fn (Builder $query, array $data): Builder => DocumentTableFilters::documentState($query, $data['value'] ?? null)),
            SelectFilter::make('engineer')->label(__('Ingénieur affecté'))->searchable()->options(fn (): array => [
                'mine' => __('Mes fonctionnels'), 'unassigned' => __('Sans ingénieur affecté'),
            ] + User::query()->whereIn('id', app(AccessScope::class)->documents(FunctionalDocument::query(), auth()->user())
                ->join('functional_document_user', 'functional_documents.id', '=', 'functional_document_user.functional_document_id')
                ->select('functional_document_user.user_id'))->orderBy('name')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    null, '' => $query,
                    'mine' => $query->whereHas('engineers', fn (Builder $users): Builder => $users->whereKey(auth()->id())),
                    'unassigned' => $query->whereDoesntHave('engineers'),
                    default => $query->whereHas('engineers', fn (Builder $users): Builder => $users->whereKey($data['value'])),
                }),
            DocumentTableFilters::dates('last_activity', __('Dernière modification'), new Expression(self::LAST_ACTIVITY)),
            SelectFilter::make('project_lifecycle')->label(__('Phase du projet'))->options(['development' => __('Développement'), 'production' => __('Production')])
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                    fn (Builder $query, string $phase): Builder => $query->whereRelation('project', 'lifecycle', $phase))),
            SelectFilter::make('project_manager')->label(__('Chef de projet'))->searchable()
                ->options(fn (): array => User::query()->whereIn('id', app(AccessScope::class)->projects(Project::query(), auth()->user())
                    ->select('projects.project_manager_id'))->orderBy('name')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                    fn (Builder $query, $manager): Builder => $query->whereRelation('project', 'project_manager_id', $manager))),
            SelectFilter::make('section')->label(__('Section présente'))->multiple()->searchable()
                ->options(fn (): array => DocumentSectionType::withTrashed()->inCatalogueOrder()->pluck('label', 'code')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['values'] ?? [],
                    fn (Builder $query, array $sections): Builder => DocumentTableFilters::displayedRevision($query,
                        fn (Builder $revision): Builder => $revision->whereHas('entries', fn (Builder $entry): Builder => $entry
                            ->whereIn('revision_elements.family_key', $sections)
                            ->whereExists(fn (QueryBuilder $child): QueryBuilder => $child->selectRaw('1')->from('revision_elements as section_children')
                                ->whereColumn('section_children.revision_id', 'revision_elements.revision_id')
                                ->whereColumn('section_children.parent_element_id', 'revision_elements.element_id')))))),
            Filter::make('open_comments')->label(__('Commentaires ouverts'))
                ->query(fn (Builder $query): Builder => DocumentTableFilters::displayedRevision($query,
                    fn (Builder $revision): Builder => $revision->whereHas('threads', fn (Builder $threads): Builder => $threads->whereNull('resolved_at')))),
            SelectFilter::make('publication')->label(__('Publication'))->options(['published' => __('Déjà publié'), 'unpublished' => __('Jamais publié')])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'published' => $query->whereRelation('revisions', 'status', 'published'),
                    'unpublished' => $query->whereDoesntHave('revisions', fn (Builder $revisions): Builder => $revisions->where('status', 'published')),
                    default => $query,
                }),
            // La révision en vigueur peut revenir à une publication plus ancienne après une suppression.
            DocumentTableFilters::dates('published_at', __('Publication en vigueur le'), new Expression(
                '(SELECT published_at FROM document_revisions WHERE document_revisions.id = functional_documents.current_published_revision_id)'
            )),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFunctionalDocuments::route('/'), 'create' => Pages\CreateFunctionalDocument::route('/create'), 'edit' => Pages\EditFunctionalDocument::route('/{record}/edit'), 'compose' => Pages\ComposeFunctionalDocument::route('/{record}/compose')];
    }

    public static function getModelLabel(): string
    {
        return __('fonctionnel');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Fonctionnels');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Documentation');
    }
}

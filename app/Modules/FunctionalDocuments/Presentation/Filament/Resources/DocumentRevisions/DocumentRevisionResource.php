<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\DocumentTableFilters;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use UnitEnum;

/** Vue globale des revisions ; le constructeur existant reste leur point d'edition. */
class DocumentRevisionResource extends Resource
{
    private const array STATES = ['draft' => 'Brouillon', 'submitted' => 'En attente de publication', 'published' => 'Publiée'];

    protected static ?string $model = DocumentRevision::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return app(AccessScope::class)->revisions(parent::getEloquentQuery(), auth()->user())
            ->with('document.project')
            ->withExists(['changes as has_word_imports' => fn (Builder $query): Builder => $query->whereNotNull('details->word_import')]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('document.project.name')->label(__('Projet'))->searchable(['name', 'code'])->sortable(),
            TextColumn::make('document.title')->label(__('Fonctionnel'))->searchable()->sortable(),
            TextColumn::make('label')->label(__('Révision'))->prefix(__('Rév. '))->searchable(query: static::searchRevision(...)),
            TextColumn::make('status')->label(__('État'))->badge()->formatStateUsing(fn (string $state): string => __(self::STATES[$state] ?? $state))
                ->color(fn (string $state): string => match ($state) {
                    'published' => 'success', 'submitted' => 'warning', default => 'gray',
                }),
            TextColumn::make('created_at')->label(__('Créée le'))->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('published_at')->label(__('Publiée le'))->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
        ])->searchPlaceholder(__('Fonctionnel, projet, révision ou équipement'))
            ->filters(static::revisionFilters(), layout: FiltersLayout::Modal)->filtersFormWidth(Width::TwoExtraLarge)->filtersFormColumns(2)
            ->recordUrl(fn (DocumentRevision $record): string => static::composerUrl($record))
            ->recordActions([
                Action::make('open')->label(__('Ouvrir'))->icon(Heroicon::ArrowTopRightOnSquare)->url(fn (DocumentRevision $record): string => static::composerUrl($record)),
                Action::make('wordImports')->label(__('Imports Word'))->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn (DocumentRevision $record): bool => (bool) $record->has_word_imports)
                    ->authorize('view')
                    ->modalContent(fn (DocumentRevision $record): View => view('filament.pages.partials.revision-word-imports', [
                        'imports' => $record->changes()->whereNotNull('details->word_import')->with('author:id,name')
                            ->reorder('id', 'desc')->get()->unique('save_version'),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel(__('Fermer')),
                Action::make('motivos')->label(__('Motivos'))->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                    ->visible(fn (DocumentRevision $record): bool => $record->status === 'published' && filled($record->publication_comment))
                    ->authorize('view')
                    ->modalHeading(fn (DocumentRevision $record): string => __('Motivos — Révision :label', ['label' => $record->label]))
                    ->modalContent(fn (DocumentRevision $record): View => view('filament.pages.partials.revision-publication-comment', [
                        'comment' => $record->publication_comment,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Fermer')),
                DeleteAction::make()
                    ->recordTitle(fn (DocumentRevision $record): string => $record->document->title.' — Révision '.$record->label)
                    ->modalDescription(__('Suppression définitive de cette révision et de ses commentaires. Les autres révisions sont conservées.'))
                    ->using(fn (DocumentRevision $record): bool => app(DeleteDocument::class)->handle($record, auth()->user())),
            ]);
    }

    private static function revisionFilters(): array
    {
        return [
            DocumentTableFilters::project('document.project')->modifyFormFieldUsing(fn (Select $field): Select => $field
                ->live()->afterStateUpdated(fn (Set $set) => $set('../functional_document_id.value', null))),
            SelectFilter::make('functional_document_id')->label(__('Fonctionnel'))
                ->relationship('document', 'title', modifyQueryUsing: fn (Builder $query): Builder => app(AccessScope::class)->documents($query, auth()->user()))
                ->modifyFormFieldUsing(fn (Select $field): Select => $field->relationship('document', 'title',
                    modifyQueryUsing: fn (Builder $query, Get $get): Builder => app(AccessScope::class)->documents($query, auth()->user())
                        ->when($get('../project_id.values'), fn (Builder $documents, array $projects): Builder => $documents->whereIn('functional_documents.project_id', $projects))))
                ->searchable()->preload(),
            SelectFilter::make('status')->label(__('État'))->options(array_map(__(...), self::STATES)),
            DocumentTableFilters::dates('published_at', __('Date de publication'), 'document_revisions.published_at'),
            SelectFilter::make('published_version')->label(__('Version publiée'))->options(['current' => __('En vigueur'), 'historical' => __('Anciennes versions')])
                ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'current' => DocumentTableFilters::publishedVersion($query, current: true),
                    'historical' => DocumentTableFilters::publishedVersion($query, current: false),
                    default => $query,
                }),
            self::revisionUser('created_by', __('Créée par'), includeMine: true),
            self::revisionUser('published_by', __('Publiée par')),
            DocumentTableFilters::dates('activity_at', __('Date de création ou de modification'), 'document_revisions.created_at', [
                'created_at' => __('Date de création'), 'updated_at' => __('Date de modification'),
            ]),
            SelectFilter::make('origin')->label(__('Origine'))->options(['word' => __('Import Word enregistré'), 'application' => __('Créée dans l’application')])
                ->query(function (Builder $query, array $data): Builder {
                    $origin = $data['value'] ?? null;
                    if (! in_array($origin, ['word', 'application'], true)) {
                        return $query;
                    }

                    $imported = fn (Builder $revisions): Builder => $revisions
                        ->whereHas('changes', fn (Builder $changes): Builder => $changes->whereNotNull('details->word_import'))
                        // L’import initial du fonctionnel est également identifiable par sa première révision.
                        ->orWhere(fn (Builder $revisions): Builder => $revisions->where('sequence_number', 0)->whereNull('base_revision_id')
                            ->where('document_revisions.id', '=', fn (QueryBuilder $first): QueryBuilder => $first
                                ->selectRaw('MIN(source_revisions.id)')->from('document_revisions as source_revisions')
                                ->whereColumn('source_revisions.functional_document_id', 'document_revisions.functional_document_id'))
                            ->whereHas('document', fn (Builder $documents): Builder => $documents->whereNotNull('word_import_key')));

                    return $origin === 'word' ? $query->where($imported) : $query->whereNot($imported);
                }),
            SelectFilter::make('reference')->label(__('Révision de référence'))->options(['first' => __('Sans référence'), 'based' => __('Basée sur une révision')])
                ->query(function (Builder $query, array $data): Builder {
                    $reference = $data['value'] ?? null;
                    $source = new Expression(
                        'COALESCE(base_revision_id, '.$query->getQuery()->getGrammar()->wrap('initial_reference->[0]->revision_id').', document_revisions.id)'
                    );

                    return match ($reference) {
                        'first' => $query->whereColumn($source, '=', 'document_revisions.id'),
                        'based' => $query->whereColumn($source, '<>', 'document_revisions.id'),
                        default => $query,
                    };
                }),
            Filter::make('open_comments')->label(__('Commentaires ouverts'))
                ->query(fn (Builder $query): Builder => $query->whereHas('threads', fn (Builder $threads): Builder => $threads->whereNull('resolved_at'))),
            Filter::make('changes')->label(__('Nature des changements'))->schema([
                Select::make('operations')->label(__('Action'))->multiple()->options(['added' => __('Ajout'), 'modified' => __('Modification'), 'deleted' => __('Suppression')]),
                Select::make('kinds')->label(__('Élément'))->multiple()->options(['equipment' => __('Équipement'), 'rubric' => __('Rubrique ou contenu')]),
            ])->query(fn (Builder $query, array $data): Builder => $query->when(($data['operations'] ?? []) !== [] || ($data['kinds'] ?? []) !== [],
                fn (Builder $revisions): Builder => $revisions->whereHas('changes', fn (Builder $changes): Builder => $changes
                    ->when($data['operations'] ?? [], fn (Builder $changes, array $operations): Builder => $changes->whereIn('operation', $operations))
                    ->when($data['kinds'] ?? [], fn (Builder $changes, array $kinds): Builder => $changes
                        ->whereHas('element', fn (Builder $elements): Builder => $elements->whereIn('kind', $kinds))))))
                ->indicateUsing(fn (array $data): ?string => ($data['operations'] ?? []) !== [] || ($data['kinds'] ?? []) !== [] ? __('Nature des changements') : null),
        ];
    }

    private static function revisionUser(string $column, string $label, bool $includeMine = false): SelectFilter
    {
        return SelectFilter::make($column)->label($label)->searchable()->options(fn (): array => ($includeMine ? ['mine' => __('Créées par moi')] : [])
            + User::query()->whereIn('id', app(AccessScope::class)->revisions(DocumentRevision::query(), auth()->user())
                ->select('document_revisions.'.$column))->orderBy('name')->pluck('name', 'id')->all())
            ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                fn (Builder $query, $value): Builder => $query->where($column, $value === 'mine' ? auth()->id() : $value)));
    }

    private static function searchRevision(Builder $query, string $search): Builder
    {
        $query = DocumentTableFilters::equipmentSearch($query, '%'.mb_strtolower($search).'%');
        $label = strtoupper($search);
        $number = null;
        if (ctype_digit($label) && strlen($label) <= 10) {
            $number = (int) $label;
            $scheme = 'numeric';
        } elseif (preg_match('/^[A-Z]{1,7}$/D', $label)) {
            $number = 0;
            foreach (str_split($label) as $letter) {
                $number = $number * 26 + ord($letter) - ord('A') + 1;
            }
            $number--;
            $scheme = 'alphabetic';
        }

        return $number !== null && $number <= 4294967295
            ? $query->orWhere(fn (Builder $revision): Builder => $revision->where('numbering_scheme', $scheme)->where('sequence_number', $number))
            : $query;
    }

    /** L'identifiant explicite ouvre la revision choisie, y compris une ancienne publication. */
    private static function composerUrl(DocumentRevision $revision): string
    {
        return FunctionalDocumentResource::getUrl('compose', ['record' => $revision->functional_document_id, 'revision' => $revision->id]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDocumentRevisions::route('/')];
    }

    public static function getModelLabel(): string
    {
        return __('révision');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Révisions');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Documentation');
    }
}

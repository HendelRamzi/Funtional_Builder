<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Vue globale des revisions ; le constructeur existant reste leur point d'edition. */
class DocumentRevisionResource extends Resource
{
    protected static ?string $model = DocumentRevision::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = 'révision';

    protected static ?string $pluralModelLabel = 'Révisions';

    protected static string|UnitEnum|null $navigationGroup = 'Documentation';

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
            TextColumn::make('document.project.name')->label('Projet')->searchable()->sortable(),
            TextColumn::make('document.title')->label('Fonctionnel')->searchable()->sortable(),
            TextColumn::make('label')->label('Révision')->prefix('Rév. '),
            TextColumn::make('numbering_scheme')->label('Numérotation')->formatStateUsing(fn (string $state): string => $state === 'numeric' ? 'Numérique' : 'Alphabétique'),
            TextColumn::make('status')->label('État')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'draft' => 'Brouillon', 'submitted' => 'En attente de publication', 'published' => 'Publiée', default => $state,
            })->color(fn (string $state): string => match ($state) {
                'published' => 'success', 'submitted' => 'warning', default => 'gray',
            }),
            TextColumn::make('created_at')->label('Créée le')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('published_at')->label('Publiée le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
        ])->filters([
            SelectFilter::make('functional_document_id')->label('Fonctionnel')->relationship('document', 'title', modifyQueryUsing: fn (Builder $query): Builder => app(AccessScope::class)->documents($query, auth()->user()))->searchable()->preload(),
            SelectFilter::make('status')->label('État')->options(['draft' => 'Brouillon', 'submitted' => 'En attente de publication', 'published' => 'Publiée']),
            SelectFilter::make('numbering_scheme')->label('Numérotation')->options(['alphabetic' => 'Alphabétique', 'numeric' => 'Numérique']),
        ])->recordUrl(fn (DocumentRevision $record): string => static::composerUrl($record))
            ->recordActions([
                Action::make('open')->label('Ouvrir')->icon(Heroicon::ArrowTopRightOnSquare)->url(fn (DocumentRevision $record): string => static::composerUrl($record)),
                Action::make('wordImports')->label('Imports Word')->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn (DocumentRevision $record): bool => (bool) $record->has_word_imports)
                    ->authorize('view')
                    ->modalContent(fn (DocumentRevision $record): View => view('filament.pages.partials.revision-word-imports', [
                        'imports' => $record->changes()->whereNotNull('details->word_import')->with('author:id,name')
                            ->reorder('id', 'desc')->get()->unique('save_version'),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                Action::make('motivos')->label('Motivos')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                    ->visible(fn (DocumentRevision $record): bool => $record->status === 'published' && filled($record->publication_comment))
                    ->authorize('view')
                    ->modalHeading(fn (DocumentRevision $record): string => 'Motivos — Révision '.$record->label)
                    ->modalContent(fn (DocumentRevision $record): View => view('filament.pages.partials.revision-publication-comment', [
                        'comment' => $record->publication_comment,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
                DeleteAction::make()
                    ->recordTitle(fn (DocumentRevision $record): string => $record->document->title.' — Révision '.$record->label)
                    ->modalDescription('Suppression définitive de cette révision et de ses commentaires. Les autres révisions sont conservées.')
                    ->using(fn (DocumentRevision $record): bool => app(DeleteDocument::class)->handle($record, auth()->user())),
            ]);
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
}

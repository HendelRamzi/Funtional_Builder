<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Application\ExportRevisionToWord;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\DocumentRevisionResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnexpectedValueException;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected Width|string|null $maxContentWidth = Width::SevenExtraLarge;

    public function getSubheading(): string
    {
        return __('Vos projets et révisions en cours');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importWord')->label(__('Importer un Word'))->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')->outlined()->visible(fn (): bool => FunctionalDocumentResource::canCreate())
                ->url(fn (): string => FunctionalDocumentResource::getUrl('index', ['action' => 'importWord'])),
            Action::make('createDocument')->label(__('Nouveau fonctionnel'))->icon(Heroicon::OutlinedDocumentPlus)
                ->visible(fn (): bool => FunctionalDocumentResource::canCreate())
                ->url(fn (): string => FunctionalDocumentResource::getUrl('create')),
        ];
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $revisions = $this->visibleRevisions();
        $drafts = (clone $revisions)->where('status', 'draft');
        if (! $user->can('revisions.update') || ! $user->can('documents.update')) {
            $drafts->whereRaw('1 = 0');
        }
        $requests = $this->requestsToReview($user);
        $openDiscussions = DocumentCommentThread::query()->whereNull('resolved_at')
            ->whereIn('revision_id', (clone $revisions)->select('document_revisions.id'))->count();

        return [
            'drafts' => (clone $drafts)->with('document.project:id,name')->latest('updated_at')->orderByDesc('id')->limit(3)->get(),
            'draftCount' => $drafts->count(),
            'requests' => (clone $requests)->latest('submitted_at')->orderByDesc('id')->limit(4)->get(),
            'requestCount' => $requests->count(),
            'openDiscussions' => $openDiscussions,
            'publications' => $revisions->where('status', 'published')->with([
                'document.project' => fn ($projects) => $projects->select('id', 'name')->withExists('currentWordTemplate'),
            ])->latest('published_at')->orderByDesc('id')->limit(3)->get(),
            'draftsUrl' => DocumentRevisionResource::canAccess() ? DocumentRevisionResource::getUrl('index', ['filters' => ['status' => ['value' => 'draft']]]) : null,
            'requestsUrl' => WorkflowRequestResource::canAccess() ? WorkflowRequestResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]]) : null,
            'discussionsUrl' => DocumentRevisionResource::canAccess() ? DocumentRevisionResource::getUrl('index', ['filters' => ['open_comments' => ['isActive' => true]]]) : null,
        ];
    }

    public function downloadPublicationAction(): Action
    {
        return Action::make('downloadPublication')->action(function (array $arguments): ?StreamedResponse {
            abort_unless(is_int($arguments['revision'] ?? null), 404);
            $revision = $this->visibleRevisions()->where('status', 'published')->findOrFail($arguments['revision']);

            try {
                return app(ExportRevisionToWord::class)->download($revision, auth()->user());
            } catch (UnexpectedValueException $error) {
                Notification::make()->title(__('Export Word impossible'))->body($error->getMessage())->warning()->send();

                return null;
            }
        });
    }

    private function visibleRevisions(): Builder
    {
        return app(AccessScope::class)->revisions(DocumentRevision::query(), auth()->user());
    }

    private function requestsToReview(User $user): Builder
    {
        $requests = WorkflowRequestResource::getEloquentQuery()->where('status', 'pending');
        if ($user->isSuperAdmin()) {
            return $requests;
        }

        if (! $user->can('requests.decide')) {
            return $requests->whereRaw('1 = 0');
        }

        return $requests->where(function (Builder $requests) use ($user): void {
            $requests->where(fn (Builder $other): Builder => $other
                ->where('type', '!=', 'revision.publish')->where('assignee_id', $user->id));
            if ($user->can('revisions.publish-production') && $user->hasRole(ApplicationRole::ProjectManager->value)) {
                $managed = $this->visibleRevisions()->whereHas('document.project', fn (Builder $projects): Builder => $projects
                    ->where('lifecycle', 'production')->where('project_manager_id', $user->id));
                $requests->orWhere(fn (Builder $publication): Builder => $publication
                    ->where('type', 'revision.publish')->where('subject_type', 'document_revision')
                    ->whereIn('subject_id', $managed->select('document_revisions.id')));
            }
        });
    }
}

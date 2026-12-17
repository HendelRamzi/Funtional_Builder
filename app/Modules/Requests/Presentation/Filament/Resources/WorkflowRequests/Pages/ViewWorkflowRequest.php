<?php

namespace App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\Pages;

use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/** Decisions atomiques et affichage limite aux modifications soumises. */
class ViewWorkflowRequest extends ViewRecord
{
    protected static string $resource = WorkflowRequestResource::class;

    protected string $view = 'filament.pages.request-review';

    protected Width|string|null $maxContentWidth = Width::SevenExtraLarge;

    protected ?array $review = null;

    public function reviewData(): array
    {
        if ($this->review !== null) {
            return $this->review;
        }

        Gate::authorize('view', $this->record->fresh());

        return $this->review = app(RequestWorkflow::class)->handler($this->record->type)->review($this->record);
    }

    #[Unexposed]
    public function getHeader(): View
    {
        return view('filament.pages.partials.request-review-header', ['review' => $this->reviewData()]);
    }

    #[Unexposed]
    public function reviewGroups(array $changes): array
    {
        $groups = [];
        foreach ($changes as $change) {
            $key = $change['equipmentId'] ?? $change['sectionId'] ?? $change['context'];
            $operation = $change['before'] === null ? 'added' : ($change['after'] === null ? 'deleted' : 'modified');
            $groups[$key] ??= [
                'title' => $change['equipment'] ?? $change['section'] ?? $change['context'],
                'section' => isset($change['equipment']) ? $change['section'] : null,
                'counts' => ['added' => 0, 'modified' => 0, 'deleted' => 0],
                'scopes' => [],
            ];
            $groups[$key]['counts'][$operation]++;
            $scope = $change['scope'] ?? (isset($change['equipment']) ? __('Équipement') : __('Section'));
            $groups[$key]['scopes'][$scope][] = [...$change, 'operation' => $operation];
        }

        return $groups;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')->label(fn (): string => $this->reviewData()['approval_label'] ?? __('Approuver'))
                ->color('success')->icon(Heroicon::Check)->requiresConfirmation()
                ->visible(fn (): bool => $this->record->status === 'pending' && auth()->user()->can('approve', $this->record))
                ->action(fn () => $this->decide('approved')),
            Action::make('reject')->label(__('Refuser'))->color('danger')->outlined()
                ->schema([Textarea::make('message')->label(__('Motif'))->required()->maxLength(3000)])
                ->visible(fn (): bool => $this->record->status === 'pending' && auth()->user()->can('reject', $this->record))
                ->action(fn (array $data) => $this->decide('rejected', $data['message'])),
            Action::make('cancel')->label(__('Retirer ma demande'))->color('gray')->link()->requiresConfirmation()
                ->visible(fn (): bool => $this->record->status === 'pending' && $this->record->requester_id === auth()->id())
                ->action(fn () => $this->decide('cancelled')),
        ];
    }

    private function decide(string $decision, ?string $message = null): void
    {
        app(RequestWorkflow::class)->decide($this->record, auth()->user(), $decision, $message);
        $this->record = $this->record->fresh();
        $this->review = null;
        Notification::make()->title(__('Requête traitée'))->success()->send();
    }
}

<?php

namespace App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\Pages;

use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

/** Decisions atomiques et affichage limite aux modifications soumises. */
class ViewWorkflowRequest extends ViewRecord
{
    protected static string $resource = WorkflowRequestResource::class;

    protected string $view = 'filament.pages.request-review';

    public function reviewData(): array
    {
        Gate::authorize('view', $this->record->fresh());

        return app(RequestWorkflow::class)->handler($this->record->type)->review($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')->label(fn (): string => $this->reviewData()['approval_label'] ?? 'Approuver')->color('success')->requiresConfirmation()->visible(fn (): bool => $this->record->status === 'pending' && auth()->user()->can('approve', $this->record))->action(fn () => $this->decide('approved')),
            Action::make('reject')->label('Refuser')->color('danger')->schema([Textarea::make('message')->label('Motif')->required()->maxLength(3000)])->visible(fn (): bool => $this->record->status === 'pending' && auth()->user()->can('reject', $this->record))->action(fn (array $data) => $this->decide('rejected', $data['message'])),
            Action::make('cancel')->label('Retirer ma demande')->color('gray')->requiresConfirmation()->visible(fn (): bool => $this->record->status === 'pending' && $this->record->requester_id === auth()->id())->action(fn () => $this->decide('cancelled')),
        ];
    }

    private function decide(string $decision, ?string $message = null): void
    {
        app(RequestWorkflow::class)->decide($this->record, auth()->user(), $decision, $message);
        $this->record = $this->record->fresh();
        Notification::make()->title('Requête traitée')->success()->send();
    }
}

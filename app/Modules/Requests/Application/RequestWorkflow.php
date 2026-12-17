<?php

namespace App\Modules\Requests\Application;

use App\Models\User;
use App\Modules\Requests\Domain\RequestHandler;
use App\Modules\Requests\Infrastructure\Eloquent\RequestEvent;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Machine a etats commune ; les roles seront ajoutes ulterieurement. */
final class RequestWorkflow
{
    /** @var array<string,class-string<RequestHandler>> */
    private array $handlers = [];

    public function register(string $type, string $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    public function handler(string $type): RequestHandler
    {
        if (! isset($this->handlers[$type])) {
            throw ValidationException::withMessages(['request' => __('Type de requete inconnu.')]);
        }

        return app($this->handlers[$type]);
    }

    public function decide(WorkflowRequest $request, User $actor, string $decision, ?string $message = null): void
    {
        if (! in_array($decision, ['approved', 'rejected', 'cancelled'], true)) {
            abort(422);
        }
        $request = $request->fresh();
        Gate::forUser($actor)->authorize(match ($decision) {
            'approved' => 'approve','rejected' => 'reject',default => 'cancel'
        }, $request);
        DB::transaction(function () use ($request, $actor, $decision, $message): void {
            if ($decision === 'cancelled') {
                abort_unless($request->requester_id === $actor->id, 403);
            }
            if (WorkflowRequest::whereKey($request->id)->where('status', 'pending')->update(['status' => $decision, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_message' => $message]) !== 1) {
                throw ValidationException::withMessages(['request' => __('Cette requete a deja ete traitee.')]);
            }
            $request = $request->fresh();
            if ($decision === 'approved') {
                $this->handler($request->type)->approve($request, $actor);
            } else {
                $this->handler($request->type)->revert($request, $actor);
            }
            RequestEvent::create(['request_id' => $request->id, 'event' => $decision, 'previous_status' => 'pending', 'new_status' => $decision, 'actor_id' => $actor->id, 'comment' => $message]);
        });
    }
}

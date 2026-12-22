<?php

namespace App\Modules\Projects\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** La mise en production publie tous les fonctionnels dans une transaction. */
final class StartProduction
{
    public function handle(Project $project, User $actor): void
    {
        Gate::forUser($actor)->authorize('startProduction', $project->fresh());
        DB::transaction(function () use ($project, $actor): void {
            if (Project::whereKey($project->id)->where('lifecycle', 'development')->update(['lifecycle' => 'production', 'production_started_at' => now(), 'production_started_by' => $actor->id]) !== 1) {
                throw ValidationException::withMessages(['document' => __('Ce projet est deja en production.')]);
            }
            $workflow = app(RevisionWorkflow::class);
            foreach ($project->documents()->get() as $document) {
                $base = $document->draft()->first() ?? $document->currentPublishedRevision;
                if (! $base) {
                    throw ValidationException::withMessages(['document' => __('Un fonctionnel ne possede aucune revision.')]);
                }
                if ($base->status === 'draft') {
                    $base = $workflow->publish($base, $actor, productionTransition: true);
                }
                if ($base->status !== 'published') {
                    throw ValidationException::withMessages(['document' => __('Revision incompatible avec la mise en production.')]);
                }
                $productionRevision = $workflow->copy($base, $actor, 'numeric', $document->nextRevisionNumber('numeric'));
                $workflow->publish($productionRevision, $actor, productionTransition: true);
            }
        });
    }
}

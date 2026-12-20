<?php

namespace App\Modules\Projects\Application;

use App\Models\User;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DetachProjectWordTemplate
{
    public function detach(Project $project, User $actor, int $templateId): bool
    {
        return DB::transaction(function () use ($project, $actor, $templateId): bool {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->getKey());
            Gate::forUser($actor)->authorize('update', $locked);

            $current = $locked->currentWordTemplate()->first();
            if ($current?->getKey() !== $templateId) {
                return false;
            }

            $current->detached_at = now();

            return $current->save();
        });
    }
}

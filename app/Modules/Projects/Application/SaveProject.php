<?php

namespace App\Modules\Projects\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Infrastructure\Eloquent\RequestEvent;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Le chef du projet est unique ; son remplacement reaffecte les demandes en attente. */
final class SaveProject
{
    public function handle(User $actor, array $data, ?Project $project = null): Project
    {
        Gate::forUser($actor)->authorize($project ? 'update' : 'create', $project ?? Project::class);
        if (! $actor->isSuperAdmin()) {
            abort_unless((int) ($data['project_manager_id'] ?? $project?->project_manager_id) === $project?->project_manager_id, 403);
            $data['project_manager_id'] = $project->project_manager_id;
        }
        $values = Validator::make($data, ['name' => ['required', 'string', 'max:255'], 'code' => ['required', 'string', 'max:100'], 'project_manager_id' => ['required', 'integer', 'exists:users,id']])->validate();
        if (! User::role(ApplicationRole::ProjectManager->value)->where('is_active', true)->whereKey($values['project_manager_id'])->exists()) {
            throw ValidationException::withMessages(['project_manager_id' => __('Sélectionnez un chef de projet actif.')]);
        }

        return DB::transaction(function () use ($actor, $values, $project): Project {
            $previous = $project?->project_manager_id;
            if ($project) {
                $project->update($values);
            } else {
                $project = Project::create([...$values, 'created_by' => $actor->id]);
            }
            $project->unsetRelation('manager');
            if ($previous !== $project->project_manager_id) {
                $revisions = DocumentRevision::whereIn('functional_document_id', $project->documents()->select('id'))->select('id');
                foreach (WorkflowRequest::where('type', 'revision.publish')->where('subject_type', 'document_revision')->where('status', 'pending')->whereIn('subject_id', $revisions)->get() as $request) {
                    $request->update(['assignee_id' => $project->project_manager_id]);
                    RequestEvent::create(['request_id' => $request->id, 'event' => 'reassigned', 'previous_status' => 'pending', 'new_status' => 'pending', 'actor_id' => $actor->id, 'details' => ['previous_assignee_id' => $previous, 'assignee_id' => $project->project_manager_id]]);
                    DB::afterCommit(fn () => Notification::make()->title(__('Demande de publication réaffectée'))->actions([Action::make('review')->label(__('Examiner'))->url(WorkflowRequestResource::getUrl('view', ['record' => $request]))])->sendToDatabase($project->manager));
                }
            }

            return $project;
        });
    }
}

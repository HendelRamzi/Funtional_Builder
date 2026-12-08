<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Point d'entrée commun à Filament et aux futurs workflows d'import. */
final class CreateFunctionalDocument
{
    public function handle(User $user, int $projectId, string $title): FunctionalDocument
    {
        $data = Validator::make(['project_id' => $projectId, 'title' => trim($title)], [
            'project_id' => ['required', 'exists:projects,id'], 'title' => ['required', 'string', 'max:255'],
        ])->validate();

        $project = Project::findOrFail($projectId);
        Gate::forUser($user)->authorize('createForProject', [FunctionalDocument::class, $project]);

        return DB::transaction(function () use ($user, $data): FunctionalDocument {
            $document = FunctionalDocument::create([...$data, 'created_by' => $user->id, 'updated_by' => $user->id]);
            $project = $document->project;
            $document->revisions()->create(['numbering_scheme' => $project->lifecycle === 'production' ? 'numeric' : 'alphabetic', 'sequence_number' => 0, 'status' => 'draft', 'metadata_snapshot' => ['document_id' => $document->id, 'title' => $document->title, 'project' => ['id' => $project->id, 'name' => $project->name, 'code' => $project->code]], 'created_by' => $user->id]);

            return $document;
        });
    }
}

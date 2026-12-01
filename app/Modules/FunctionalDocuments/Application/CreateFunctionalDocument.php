<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Point d'entrée commun à Filament et aux futurs workflows d'import. */
final class CreateFunctionalDocument
{
    public function handle(User $user, int $projectId, string $title): FunctionalDocument
    {
        $data = Validator::make(['project_id' => $projectId, 'title' => trim($title)], [
            'project_id' => ['required', 'exists:projects,id'], 'title' => ['required', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($user, $data): FunctionalDocument {
            $document = FunctionalDocument::create([...$data, 'created_by' => $user->id, 'updated_by' => $user->id]);
            $document->draft()->create();

            return $document;
        });
    }
}

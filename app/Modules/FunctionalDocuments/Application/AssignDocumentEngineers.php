<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Les affectations donnent acces au contenu, pas des permissions d'administration. */
final class AssignDocumentEngineers
{
    public function handle(FunctionalDocument $document, User $actor, array $ids): void
    {
        Gate::forUser($actor)->authorize('assignEngineers', $document);
        Validator::make(['engineers' => $ids], ['engineers' => ['array'], 'engineers.*' => ['integer', 'distinct', 'exists:users,id']])->validate();
        $ids = array_map('intval', $ids);
        if (User::role(ApplicationRole::Engineer->value)->where('is_active', true)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['engineers' => __('Sélectionnez uniquement des ingénieurs actifs.')]);
        }
        DB::transaction(fn () => $document->engineers()->syncWithPivotValues($ids, ['assigned_by' => $actor->id]));
    }
}

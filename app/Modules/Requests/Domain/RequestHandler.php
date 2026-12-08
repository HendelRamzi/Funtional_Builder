<?php

namespace App\Modules\Requests\Domain;

use App\Models\User;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;

/** Le domaine concerne execute l'effet metier de la requete. */
interface RequestHandler
{
    public function approve(WorkflowRequest $request, User $actor): void;

    public function revert(WorkflowRequest $request, User $actor): void;

    public function review(WorkflowRequest $request): array;
}

<?php

namespace App\Modules\FunctionalDocuments\Application\Policies;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;

/** Accès partagé explicite pour la phase actuelle ; droits fins à introduire ultérieurement. */
class FunctionalDocumentPolicy
{
    public function viewAny(?User $user): bool
    {
        return $user !== null;
    }

    public function view(?User $user, FunctionalDocument $record): bool
    {
        return $user !== null;
    }

    public function create(?User $user): bool
    {
        return $user !== null;
    }

    public function update(?User $user, FunctionalDocument $record): bool
    {
        return $user !== null;
    }

    public function delete(?User $user, FunctionalDocument $record): bool
    {
        return false;
    }

    public function deleteAny(?User $user): bool
    {
        return false;
    }
}

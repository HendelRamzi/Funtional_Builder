<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use Illuminate\Validation\ValidationException;

/** Bail d'édition atomique, propre à un onglet et indépendant des commentaires. */
final class DraftLock
{
    public function acquire(DocumentDraft $draft, User $user, string $token): bool
    {
        return DocumentDraft::whereKey($draft->id)
            ->where(fn ($query) => $query->whereNull('lock_expires_at')->orWhere('lock_expires_at', '<=', now())
                ->orWhere(fn ($same) => $same->where('lock_owner_id', $user->id)->where('lock_token', $token)))
            ->update(['lock_owner_id' => $user->id, 'lock_token' => $token, 'lock_expires_at' => now()->addMinutes(15)]) === 1;
    }

    public function renew(DocumentDraft $draft, User $user, string $token): bool
    {
        return DocumentDraft::whereKey($draft->id)->where('lock_owner_id', $user->id)->where('lock_token', $token)
            ->where('lock_expires_at', '>', now())->update(['lock_expires_at' => now()->addMinutes(15)]) === 1;
    }

    public function assertOwned(DocumentDraft $draft, User $user, string $token, int $version): void
    {
        if ($draft->lock_owner_id !== $user->id || $draft->lock_token !== $token || $draft->lock_expires_at?->isPast() !== false) {
            throw ValidationException::withMessages(['document' => 'Le verrou a expiré ou appartient à une autre session. Votre saisie est conservée.']);
        }
        if ($draft->version !== $version) {
            throw ValidationException::withMessages(['document' => 'Une autre version a été enregistrée. Votre saisie est conservée ; rechargez avant de poursuivre.']);
        }
    }

    public function release(DocumentDraft $draft, User $user, string $token): void
    {
        DocumentDraft::whereKey($draft->id)->where('lock_owner_id', $user->id)->where('lock_token', $token)
            ->update(['lock_owner_id' => null, 'lock_token' => null, 'lock_expires_at' => null]);
    }
}

<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRubric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Discussions enregistrées immédiatement, indépendamment du verrou documentaire. */
final class DocumentComments
{
    public function post(DocumentDraft $draft, User $user, ?string $equipmentId, ?string $rubricId, string $body, ?string $reply = null, ?array $editing = null): void
    {
        $body = trim($body);
        Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:3000']])->validate();
        DB::transaction(function () use ($draft, $user, $equipmentId, $rubricId, $body, $reply, $editing): void {
            if ($editing !== null) {
                $thread = $this->thread($draft, $editing[0]);
                $message = $thread->messages()->findOrFail($editing[1]);
                abort_unless($message->author_id === $user->id, 403);
                $message->update(['body' => $body, 'edited_at' => now()]);

                return;
            }
            if ($reply !== null) {
                $thread = $this->thread($draft, $reply);
                abort_if($thread->resolved_at !== null, 422, 'Rouvrez la discussion avant de répondre.');
            } else {
                $model = $rubricId !== null ? DocumentRubric::class : DocumentEquipment::class;
                $target = $model::withTrashed()->where('draft_id', $draft->id)->findOrFail($rubricId ?? $equipmentId);
                $thread = DocumentCommentThread::create([
                    'draft_id' => $draft->id, 'equipment_id' => $rubricId === null ? $target->id : null,
                    'rubric_id' => $rubricId === null ? null : $target->id, 'created_by' => $user->id,
                ]);
            }
            $thread->messages()->create(['body' => $body, 'author_id' => $user->id]);
        });
    }

    public function deleteMessage(DocumentDraft $draft, User $user, string $threadId, string $messageId): void
    {
        DB::transaction(function () use ($draft, $user, $threadId, $messageId): void {
            $thread = $this->thread($draft, $threadId);
            $message = $thread->messages()->findOrFail($messageId);
            abort_unless($message->author_id === $user->id, 403);
            $message->delete();
            if (! $thread->messages()->exists()) {
                $thread->delete();
            }
        });
    }

    public function toggleResolution(DocumentDraft $draft, User $user, string $threadId): void
    {
        DB::transaction(function () use ($draft, $user, $threadId): void {
            $thread = $this->thread($draft, $threadId);
            $thread->update(['resolved_at' => $thread->resolved_at ? null : now(), 'resolved_by' => $thread->resolved_at ? null : $user->id]);
        });
    }

    private function thread(DocumentDraft $draft, string $id): DocumentCommentThread
    {
        return $draft->threads()->lockForUpdate()->findOrFail($id);
    }
}

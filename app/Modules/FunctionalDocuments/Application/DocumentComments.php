<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Discussions enregistrées immédiatement, indépendamment de la sauvegarde du contenu. */
final class DocumentComments
{
    public function carryForward(DocumentRevision $source, DocumentRevision $revision): void
    {
        $threads = $source->threads()->whereIn('element_id', $revision->entries()->reorder()->select('element_id'))
            ->with('messages')->get();
        foreach ($threads as $thread) {
            $copy = $revision->threads()->save($thread->replicate(['id']));
            foreach ($thread->messages as $message) {
                $copy->messages()->save($message->replicate(['id']));
            }
        }
    }

    public function post(DocumentRevision $draft, User $user, ?string $equipmentId, ?string $rubricId, string $body, ?string $reply = null, ?array $editing = null): void
    {
        Gate::forUser($user)->authorize('comment', $draft->fresh());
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
                $tree = app(RevisionStore::class)->read($draft)->toArray();
                $nodes = app(RevisionContent::class)->index($tree);
                $target = $rubricId ?? $equipmentId;
                abort_unless($target && isset($nodes[$target]) && (isset($nodes[$target]['type']) || isset($nodes[$target]['definition'])), 422, 'Enregistrez ce bloc avant de le commenter.');
                $version = $draft->entries()->where('element_id', $target)->value('element_version_id');
                $thread = DocumentCommentThread::create(['revision_id' => $draft->id, 'functional_document_id' => $draft->functional_document_id, 'element_id' => $target, 'context_version_id' => $version, 'created_by' => $user->id]);
            }
            $thread->messages()->create(['body' => $body, 'author_id' => $user->id]);
        });
    }

    public function deleteMessage(DocumentRevision $draft, User $user, string $threadId, string $messageId): void
    {
        Gate::forUser($user)->authorize('comment', $draft->fresh());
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

    public function toggleResolution(DocumentRevision $draft, User $user, string $threadId): void
    {
        DB::transaction(function () use ($draft, $user, $threadId): void {
            $thread = $this->thread($draft, $threadId);
            $thread->update(['resolved_at' => $thread->resolved_at ? null : now(), 'resolved_by' => $thread->resolved_at ? null : $user->id]);
        });
    }

    private function thread(DocumentRevision $draft, string $id): DocumentCommentThread
    {
        return $draft->threads()->findOrFail($id);
    }
}

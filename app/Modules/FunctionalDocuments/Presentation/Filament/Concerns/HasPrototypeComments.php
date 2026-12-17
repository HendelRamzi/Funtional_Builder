<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Bac à sable de discussion : auteur connecté et messages sans écriture en base. */
trait HasPrototypeComments
{
    #[Locked]
    public array $commentThreads = [];

    #[Locked]
    public ?array $commentTarget = null;

    #[Locked]
    public ?string $replyToComment = null;

    #[Locked]
    public ?array $editingComment = null;

    public array $commentDraft = ['body' => ''];

    public function commentForm(Schema $schema): Schema
    {
        return $schema->statePath('commentDraft')->components([
            Textarea::make('body')->label(__('Message'))->required()->maxLength(3000)->rows(3),
        ]);
    }

    /** Chaque instance clonée reçoit sa propre action d'en-tête. */
    protected function prototypeCommentAction(): Action
    {
        return Action::make('comments')->label(__('Commentaires'))->iconButton()
            ->icon(function (array $arguments, Builder|Repeater $component): Heroicon {
                $context = $this->commentContext($component, $arguments);
                $counts = $this->commentCounts($context['equipment'] ?? '', $context['rubric'] ?? null);

                return $counts['open'] ? Heroicon::ChatBubbleLeftEllipsis
                    : ($counts['resolved'] ? Heroicon::ClipboardDocumentCheck : Heroicon::OutlinedChatBubbleLeft);
            })
            ->color(function (array $arguments, Builder|Repeater $component): string {
                $context = $this->commentContext($component, $arguments);
                $counts = $this->commentCounts($context['equipment'] ?? '', $context['rubric'] ?? null);

                return $counts['open'] ? 'warning' : ($counts['resolved'] ? 'success' : 'gray');
            })
            ->badge(function (array $arguments, Builder|Repeater $component): ?int {
                $context = $this->commentContext($component, $arguments);
                $counts = $this->commentCounts($context['equipment'] ?? '', $context['rubric'] ?? null);

                return ($counts['open'] + $counts['resolved']) ?: null;
            })
            ->tooltip(function (array $arguments, Builder|Repeater $component): string {
                $context = $this->commentContext($component, $arguments);
                $counts = $this->commentCounts($context['equipment'] ?? '', $context['rubric'] ?? null);

                return $counts['open'] + $counts['resolved'] === 0 ? 'Ajouter un commentaire'
                    : $counts['open'].' discussion(s) ouverte(s) · '.$counts['resolved'].' résolue(s)';
            })
            ->action(function (array $arguments, Builder|Repeater $component): void {
                $context = $this->commentContext($component, $arguments);
                abort_if($context === [], 404);
                $this->showPrototypeComments($context);
            });
    }

    protected function commentContext(Builder|Repeater $component, array $arguments): array
    {
        $key = $arguments['item'] ?? null;
        if ($key === null || ! isset(($component->getRawState() ?? [])[$key])) {
            return [];
        }
        $rubric = $component instanceof Builder ? (string) $key : null;
        $equipment = $rubric === null ? (string) $key
            : (string) str($component->getStatePath())->afterLast('.equipments.')->before('.rubrics');
        $state = $this->findCommentEquipment($equipment);
        if ($state === null || ($rubric !== null && ! isset($state['rubrics'][$rubric]))) {
            return [];
        }
        $title = $state['tag'] ?? __('Nouvel équipement');
        if ($rubric !== null) {
            $id = (int) str($state['rubrics'][$rubric]['type'])->after('rubric_')->toString();
            $title .= ' · '.($this->rubricDefinition($id)['label'] ?? __('Rubrique'));
        }

        return ['equipment' => $equipment, 'rubric' => $rubric, 'title' => $title, 'aggregate' => false, 'filter' => 'all'];
    }

    /** Point d'entrée du sommaire : inclut les discussions des rubriques de l'équipement. */
    public function openEquipmentComments(string $equipment, string $filter = 'all'): void
    {
        abort_unless(in_array($filter, ['all', 'open', 'resolved'], true), 422);
        $state = $this->findCommentEquipment($equipment);
        abort_if($state === null, 404);
        $this->showPrototypeComments([
            'equipment' => $equipment, 'rubric' => null, 'title' => $state['tag'] ?? __('Nouvel équipement'),
            'aggregate' => true, 'filter' => $filter,
        ]);
    }

    protected function showPrototypeComments(array $target): void
    {
        $this->commentTarget = $target;
        $this->cancelCommentEdit();
        $this->dispatch('open-modal', id: 'document-comments');
    }

    protected function findCommentEquipment(string $key): ?array
    {
        foreach ($this->data['sections'] ?? [] as $section) {
            if (isset($section['data']['equipments'][$key])) {
                return $section['data']['equipments'][$key];
            }
        }

        return null;
    }

    /** Ignore les discussions de cartes supprimées, sans modifier le contenu documentaire. */
    public function commentCounts(string $equipment, ?string $rubric = null, bool $aggregate = false): array
    {
        $counts = ['open' => 0, 'resolved' => 0];
        $state = $this->findCommentEquipment($equipment);
        if ($state === null) {
            return $counts;
        }
        foreach ($this->commentThreads as $thread) {
            if ($thread['equipment'] !== $equipment || (! $aggregate && $thread['rubric'] !== $rubric)) {
                continue;
            }
            if ($thread['rubric'] !== null && ! isset($state['rubrics'][$thread['rubric']])) {
                continue;
            }
            $counts[$thread['resolved'] ? 'resolved' : 'open']++;
        }

        return $counts;
    }

    public function visibleCommentThreads(): array
    {
        return array_filter($this->commentThreads, function (array $thread): bool {
            if (! $this->commentBelongsToSelection($thread)) {
                return false;
            }

            return match ($this->commentTarget['filter']) {
                'open' => ! $thread['resolved'], 'resolved' => $thread['resolved'], default => true,
            };
        });
    }

    protected function commentBelongsToSelection(array $thread): bool
    {
        if ($this->commentTarget === null || $thread['equipment'] !== $this->commentTarget['equipment']) {
            return false;
        }
        $state = $this->findCommentEquipment($thread['equipment']);
        if ($state === null || ($thread['rubric'] !== null && ! isset($state['rubrics'][$thread['rubric']]))) {
            return false;
        }

        return $this->commentTarget['aggregate'] || $thread['rubric'] === $this->commentTarget['rubric'];
    }

    protected function selectedCommentThread(string $id): array
    {
        $thread = $this->commentThreads[$id] ?? null;
        abort_unless($thread !== null && $this->commentBelongsToSelection($thread), 404);

        return $thread;
    }

    /** L'identité provient de la session, jamais du formulaire envoyé. */
    public function prototypeCommentAuthor(): array
    {
        $user = auth()->user();
        abort_if($user === null, 401);

        return ['id' => 'user:'.$user->getAuthIdentifier(), 'name' => $user->name];
    }

    public function submitComment(): void
    {
        abort_if($this->commentTarget === null, 404);
        $state = $this->findCommentEquipment($this->commentTarget['equipment']);
        abort_if($state === null || ($this->commentTarget['rubric'] !== null && ! isset($state['rubrics'][$this->commentTarget['rubric']])), 404);
        $this->commentDraft['body'] = trim((string) ($this->commentDraft['body'] ?? ''));
        $data = $this->commentForm->getState();
        $author = $this->prototypeCommentAuthor();
        if ($this->editingComment !== null) {
            [$threadId, $messageId] = $this->editingComment;
            $thread = $this->selectedCommentThread($threadId);
            abort_unless(isset($thread['messages'][$messageId]) && $thread['messages'][$messageId]['author']['id'] === $author['id'], 403);
            $this->commentThreads[$threadId]['messages'][$messageId]['body'] = $data['body'];
            $this->commentThreads[$threadId]['messages'][$messageId]['edited_at'] = now()->toIso8601String();
        } else {
            $threadId = $this->replyToComment;
            if ($threadId !== null) {
                $thread = $this->selectedCommentThread($threadId);
                if ($thread['resolved']) {
                    throw ValidationException::withMessages(['commentDraft.body' => __('Rouvrez la discussion pour y répondre.')]);
                }
            } else {
                $threadId = (string) Str::uuid();
                $this->commentThreads[$threadId] = [
                    'equipment' => $this->commentTarget['equipment'], 'rubric' => $this->commentTarget['rubric'],
                    'title' => $this->commentTarget['title'], 'resolved' => false, 'resolved_by' => null,
                    'messages' => [],
                ];
            }
            $this->commentThreads[$threadId]['messages'][(string) Str::uuid()] = [
                'body' => $data['body'], 'author' => $author, 'created_at' => now()->toIso8601String(), 'edited_at' => null,
            ];
        }
        $this->commentTarget['filter'] = 'all';
        $this->cancelCommentEdit();
    }

    public function replyToCommentThread(string $id): void
    {
        $thread = $this->selectedCommentThread($id);
        abort_if($thread['resolved'], 422);
        $this->cancelCommentEdit();
        $this->replyToComment = $id;
    }

    public function editPrototypeComment(string $threadId, string $messageId): void
    {
        $thread = $this->selectedCommentThread($threadId);
        $message = $thread['messages'][$messageId] ?? null;
        abort_unless($message !== null && $message['author']['id'] === $this->prototypeCommentAuthor()['id'], 403);
        $this->cancelCommentEdit();
        $this->editingComment = [$threadId, $messageId];
        $this->commentDraft['body'] = $message['body'];
    }

    public function deletePrototypeComment(string $threadId, string $messageId): void
    {
        $thread = $this->selectedCommentThread($threadId);
        abort_unless(isset($thread['messages'][$messageId]) && $thread['messages'][$messageId]['author']['id'] === $this->prototypeCommentAuthor()['id'], 403);
        unset($this->commentThreads[$threadId]['messages'][$messageId]);
        if ($this->commentThreads[$threadId]['messages'] === []) {
            unset($this->commentThreads[$threadId]);
        }
        $this->cancelCommentEdit();
    }

    public function toggleCommentResolution(string $id): void
    {
        $thread = $this->selectedCommentThread($id);
        $this->commentThreads[$id]['resolved'] = ! $thread['resolved'];
        $this->commentThreads[$id]['resolved_by'] = $thread['resolved'] ? null : $this->prototypeCommentAuthor()['name'];
        $this->cancelCommentEdit();
    }

    public function cancelCommentEdit(): void
    {
        $this->replyToComment = null;
        $this->editingComment = null;
        $this->resetValidation('commentDraft.body');
        $this->commentForm->fill(['body' => '']);
    }
}

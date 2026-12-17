{{-- Prototype de conversation : tous les messages sont échappés et les écritures restent en mémoire. --}}
<div @if (method_exists($this, 'refreshComments')) wire:poll.visible.10s="refreshComments" @endif style="display: grid; gap: 1.5rem;">
    <x-filament::badge color="gray">{{ method_exists($this, 'saveDocument') ? __('Commentaires enregistrés immédiatement') : __('Essai en mémoire · réinitialisé au rechargement') }}</x-filament::badge>

    @forelse ($this->visibleCommentThreads() as $threadId => $thread)
        <x-filament::section wire:key="comment-section-{{ $threadId }}" :heading="$thread['title']" compact :secondary="$thread['resolved']">
            <div style="display: grid; gap: 1rem;" wire:key="comment-thread-{{ $threadId }}">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap;">
                    <x-filament::badge :color="$thread['resolved'] ? 'success' : 'warning'" :icon="$thread['resolved'] ? 'heroicon-o-clipboard-document-check' : 'heroicon-o-chat-bubble-left-ellipsis'">
                        {{ $thread['resolved'] ? __('Résolu') : 'Discussion ouverte' }}
                    </x-filament::badge>
                    <x-filament::button size="sm" color="gray" outlined :icon="$thread['resolved'] ? 'heroicon-o-arrow-path' : 'heroicon-o-clipboard-document-check'" wire:click="toggleCommentResolution('{{ $threadId }}')">
                        {{ $thread['resolved'] ? __('Rouvrir') : __('Résoudre') }}
                    </x-filament::button>
                </div>
                @foreach ($thread['messages'] as $messageId => $message)
                    <article wire:key="comment-message-{{ $messageId }}" style="display: grid; gap: .5rem; padding-inline-start: .75rem; border-inline-start: 2px solid rgb(148 163 184 / .35);">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: .5rem;">
                            <div style="display: grid; gap: .15rem;">
                                <span style="font-weight: 600;">{{ $message['author']['name'] }}</span>
                                <span style="font-size: .75rem; opacity: .65;">{{ \Illuminate\Support\Carbon::parse($message['created_at'])->locale('fr')->diffForHumans() }}{{ $message['edited_at'] ? __(' · modifié') : '' }}</span>
                            </div>
                            @if ($message['author']['id'] === $this->prototypeCommentAuthor()['id'])
                                <div style="display: flex; gap: .25rem;">
                                    <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" label="{{ __('Modifier le message') }}" wire:click="editPrototypeComment('{{ $threadId }}', '{{ $messageId }}')" />
                                    <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="{{ __('Supprimer le message') }}" wire:confirm="{{ __('Supprimer ce message de l’essai ?') }}" wire:click="deletePrototypeComment('{{ $threadId }}', '{{ $messageId }}')" />
                                </div>
                            @endif
                        </div>
                        <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $message['body'] }}</p>
                    </article>
                @endforeach
                @if ($thread['resolved'])
                    <p style="font-size: .8rem; opacity: .7;">Résolu par {{ $thread['resolved_by'] }}.</p>
                @else
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-arrow-uturn-left" wire:click="replyToCommentThread('{{ $threadId }}')">{{ __('Répondre à cette discussion') }}</x-filament::button>
                @endif
            </div>
        </x-filament::section>
    @empty
        <p style="opacity: .7;">{{ __('Aucune discussion dans cette sélection. Ajoutez le premier commentaire.') }}</p>
    @endforelse

    <x-filament::section :heading="$this->editingComment ? 'Modifier le message' : ($this->replyToComment ? 'Répondre à la discussion' : 'Nouvelle discussion')" compact>
        <form wire:submit="submitComment" style="display: grid; gap: 1rem;">
            {{ $this->commentForm }}
            <div style="display: flex; gap: .75rem; flex-wrap: wrap;">
                <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="submitComment">
                    {{ $this->editingComment ? __('Enregistrer') : ($this->replyToComment ? __('Répondre') : 'Ajouter le commentaire') }}
                </x-filament::button>
                @if ($this->editingComment || $this->replyToComment)
                    <x-filament::button color="gray" outlined wire:click="cancelCommentEdit">{{ __('Annuler') }}</x-filament::button>
                @endif
            </div>
        </form>
    </x-filament::section>
</div>

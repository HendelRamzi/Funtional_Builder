@php
    $threads = $this->visibleCommentThreads();
    $author = $this->prototypeCommentAuthor();
    $isEditing = $this->editingComment || $this->replyToComment;
@endphp

<aside class="tb-comments tb-card" aria-labelledby="test-builder-comments">
    <header class="tb-comments-header">
        <h2 id="test-builder-comments">
            <x-filament::icon icon="heroicon-o-chat-bubble-left" />
            {{ __('Commentaires') }}
            <span class="tb-comment-count">{{ count($threads) }}</span>
        </h2>
        <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="{{ __('Fermer les commentaires') }}" wire:click="closeComments" />
        <p>{{ $this->commentTarget['title'] }}</p>
    </header>

    <div class="tb-threads">
        @forelse ($threads as $threadId => $thread)
            <section class="tb-thread" wire:key="test-builder-thread-{{ $threadId }}">
                @if ($thread['title'] !== $this->commentTarget['title'])
                    <h3>{{ $thread['title'] }}</h3>
                @endif
                @foreach ($thread['messages'] as $messageId => $message)
                    <article class="tb-message" wire:key="test-builder-message-{{ $messageId }}">
                        <div class="tb-message-header">
                            <span class="tb-avatar" aria-hidden="true">{{ str($message['author']['name'])->trim()->initials() }}</span>
                            <div>
                                <span>{{ $message['author']['name'] }}</span>
                                <time datetime="{{ $message['created_at'] }}">{{ \Illuminate\Support\Carbon::parse($message['created_at'])->locale('fr')->diffForHumans() }}{{ $message['edited_at'] ? __(' · modifié') : '' }}</time>
                            </div>
                            @if ($message['author']['id'] === $author['id'])
                                <div class="tb-message-actions">
                                    <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" label="{{ __('Modifier le message') }}" wire:click="editPrototypeComment('{{ $threadId }}', '{{ $messageId }}')" />
                                    <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="{{ __('Supprimer le message') }}" wire:confirm="{{ __('Supprimer ce message de l’essai ?') }}" wire:click="deletePrototypeComment('{{ $threadId }}', '{{ $messageId }}')" />
                                </div>
                            @endif
                        </div>
                        <p>{{ $message['body'] }}</p>
                    </article>
                @endforeach

                <div class="tb-thread-actions">
                    @if ($thread['resolved'])
                        <span>Résolu par {{ $thread['resolved_by'] }}</span>
                    @else
                        <x-filament::button size="xs" color="gray" outlined wire:click="replyToCommentThread('{{ $threadId }}')">{{ __('Répondre') }}</x-filament::button>
                    @endif
                    <x-filament::button size="xs" color="gray" outlined wire:click="toggleCommentResolution('{{ $threadId }}')">
                        {{ $thread['resolved'] ? __('Rouvrir') : __('Résoudre') }}
                    </x-filament::button>
                </div>
            </section>
        @empty
            <p class="tb-empty">{{ __('Aucune discussion dans cette sélection.') }}</p>
        @endforelse
    </div>

    <form class="tb-comment-composer" wire:submit="submitComment">
        @if ($isEditing)
            <p>{{ $this->editingComment ? __('Modifier le message') : __('Répondre à la discussion') }}</p>
        @endif
        {{ $this->commentForm }}
        <div class="tb-composer-actions">
            @if ($isEditing)
                <x-filament::button color="gray" outlined wire:click="cancelCommentEdit">{{ __('Annuler') }}</x-filament::button>
            @endif
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="submitComment">
                {{ $this->editingComment ? __('Enregistrer') : ($this->replyToComment ? __('Répondre') : __('Publier')) }}
            </x-filament::button>
        </div>
    </form>
</aside>

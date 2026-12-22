<div wire:partial="document-comments-panel" style="display: contents;">
    <x-filament::modal id="document-comments" slide-over width="lg" :heading="__('Commentaires — :title', ['title' => $composer->commentTarget['title'] ?? ''])" icon="heroicon-o-chat-bubble-left-right">
        @if ($composer->commentTarget)
            @include('filament.pages.partials.document-comments')
        @endif
    </x-filament::modal>
</div>

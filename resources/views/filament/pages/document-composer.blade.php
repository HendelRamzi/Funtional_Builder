<x-filament-panels::page>
    @include('filament.pages.partials.rubric-revision-styles')
    @if (method_exists($this, 'saveDocument'))
        {{-- L'avertissement porte sur le document ; les commentaires sont déjà enregistrés séparément. --}}
        <div hidden wire:poll.60s="refreshDocumentStatus"
             x-data="{ baseline: JSON.stringify($wire.data), deletionBaseline: JSON.stringify($wire.revisionDeleted) }"
             x-on:document-saved.window="baseline = JSON.stringify($wire.data); deletionBaseline = JSON.stringify($wire.revisionDeleted)"
             x-on:focus.window="$wire.refreshDocumentStatus()"
             x-on:beforeunload.window="if (baseline !== JSON.stringify($wire.data) || deletionBaseline !== JSON.stringify($wire.revisionDeleted)) { $event.preventDefault(); $event.returnValue = ''; }"
             x-on:livewire:navigate.window="if ((baseline !== JSON.stringify($wire.data) || deletionBaseline !== JSON.stringify($wire.revisionDeleted)) &amp;&amp; ! window.confirm('Des modifications ne sont pas enregistrées. Quitter sans sauvegarder ?')) { $event.preventDefault(); }">
        </div>
    @endif
    {{-- Le filtre ne modifie jamais l'état du formulaire : les cartes restent montées. --}}
    <div x-data="@include('filament.pages.partials.document-navigation-state')" x-on:form-validation-error.window="query = ''"
        x-on:document-validation-focus.window="focusValidationIssue($event.detail)" class="document-workspace">
        <style>
            .document-workspace { display: grid; gap: 1.5rem; align-items: start; }
            .document-validation-summary { grid-column: 1 / -1; }
            .document-structure { min-width: 0; }
            .document-index-desktop { display: none; }
            .document-index-list { max-height: 60vh; overflow-y: auto; overscroll-behavior: contain; display: grid; gap: 1rem; }
            .document-index-card { display: flex; align-items: center; gap: .5rem; border-radius: .5rem; border: 1px solid transparent; }
            .document-index-card:hover, .document-index-card:focus-within, .document-index-card[data-active="true"] { background: rgb(245 158 11 / .1); border-color: rgb(245 158 11 / .35); }
            .document-index-link { flex: 1; min-width: 0; border-radius: .5rem; padding: .65rem .75rem; text-align: start; cursor: pointer; display: grid; gap: .2rem; overflow-wrap: anywhere; }
            .document-index-comments { display: flex; flex-shrink: 0; gap: .375rem; padding-inline-end: .65rem; }
            .document-index-link:focus-visible { outline: 2px solid #d97706; outline-offset: 2px; }
            .document-index-description { font-size: .8rem; opacity: .7; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .document-structure [data-navigation-hidden] { display: none !important; }
            .document-equipment-target { scroll-margin-top: 7rem; }
            .document-equipment-highlight { outline: 2px solid #d97706; outline-offset: 3px; border-radius: .75rem; }
            @media (min-width: 1024px) {
                .document-workspace { grid-template-columns: minmax(0, 3fr) minmax(16rem, 1fr); }
                .document-index-desktop { display: block; position: sticky; top: 6rem; }
                .document-index-mobile { display: none; }
            }
            @media (prefers-reduced-motion: reduce) { .document-equipment-target { scroll-behavior: auto; } }
        </style>

        @if (method_exists($this, 'saveDocument'))
            @include('filament.pages.partials.document-validation-summary')
        @endif

        <div class="document-index-mobile">
            <x-filament::button color="gray" outlined icon="heroicon-o-list-bullet" x-on:click="$dispatch('open-modal', { id: 'document-index-mobile' })">
                Sommaire
            </x-filament::button>
        </div>

        <main class="document-structure" x-ref="structure" aria-label="Structure du document">
            <div x-cloak x-show="query.trim() && matchingItems.length === 0" style="margin-bottom: 1rem;">
                <x-filament::section heading="Aucun équipement trouvé" description="Essayez un autre tag ou effacez la recherche pour retrouver tous les équipements.">
                    <x-filament::button color="gray" outlined x-on:click="query = ''">Tout afficher</x-filament::button>
                </x-filament::section>
            </div>
            <form wire:submit="validateDocument"
                @if (method_exists($this, 'saveDocument'))
                    x-on:click="if ($event.target.closest('[data-document-rubric-picker] .fi-fo-builder-block-picker > .fi-dropdown-trigger')) $wire.refreshDocumentStatus()"
                @endif
            >
                {{ $this->form }}
                <div style="margin-top: 1.5rem;">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="validateDocument">
                        {{ method_exists($this, 'saveDocument') ? 'Vérifier le contenu' : 'Vérifier le formulaire sans enregistrer' }}
                    </x-filament::button>
                </div>
            </form>
        </main>

        <aside class="document-index-desktop" aria-label="Sommaire du document">
            <x-filament::section heading="Sommaire" icon="heroicon-o-list-bullet" description="Recherchez un tag ou accédez directement à un équipement.">
                @include('filament.pages.partials.document-navigation', ['navigationId' => 'desktop'])
            </x-filament::section>
        </aside>

        <x-filament::modal id="document-index-mobile" slide-over width="sm" heading="Sommaire" icon="heroicon-o-list-bullet">
            @include('filament.pages.partials.document-navigation', ['navigationId' => 'mobile'])
        </x-filament::modal>
        <x-filament::modal id="document-comments" slide-over width="lg" :heading="'Commentaires — '.($this->commentTarget['title'] ?? '')" icon="heroicon-o-chat-bubble-left-right">
            @if ($this->commentTarget)
                @include('filament.pages.partials.document-comments')
            @endif
        </x-filament::modal>
    </div>
</x-filament-panels::page>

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
            .document-index {
                --index-surface: white;
                --index-border: var(--gray-200);
                --index-muted: var(--gray-600);
                --index-hover: var(--gray-50);
                --index-accent: var(--primary-700);
                --index-active: color-mix(in srgb, var(--primary-500) 12%, transparent);
                overflow: hidden;
                border: 1px solid var(--index-border);
                border-radius: .875rem;
                background: var(--index-surface);
                font-size: .875rem;
            }
            .dark .document-index {
                --index-surface: var(--gray-900);
                --index-border: var(--gray-800);
                --index-muted: var(--gray-400);
                --index-hover: var(--gray-800);
                --index-accent: var(--primary-400);
                --index-active: color-mix(in srgb, var(--primary-500) 12%, transparent);
            }
            .document-index-header, .document-index-toolbar, .document-index-footer {
                display: flex; align-items: center; justify-content: space-between; gap: .5rem;
            }
            .document-index-header, .document-index-footer { padding: .75rem .875rem; }
            .document-index-header { border-bottom: 1px solid var(--index-border); }
            .document-index-header h2 { display: flex; align-items: center; gap: .5rem; font-weight: 600; }
            .document-index-header .fi-icon, .document-index-group-toggle .fi-icon { width: 1rem; height: 1rem; flex: none; color: var(--index-muted); }
            .document-index-count, .document-index-description, .document-index-empty { color: var(--index-muted); font-size: .75rem; }
            .document-index-count { font-variant-numeric: tabular-nums; white-space: nowrap; }
            .document-index-controls { display: grid; gap: .75rem; padding: .875rem .875rem .75rem; }
            .document-index-toolbar { flex-wrap: wrap; }
            .document-index-fold { display: flex; gap: .125rem; }
            .document-index-filters { display: inline-flex; gap: .125rem; padding: .125rem; border: 1px solid var(--index-border); border-radius: .5rem; }
            .document-index-filters button { padding: .25rem .5rem; border-radius: .375rem; font-size: .75rem; cursor: pointer; color: var(--index-muted); }
            .document-index-filters button[aria-pressed="true"] { background: var(--index-active); color: var(--index-accent); font-weight: 600; }
            .document-index-list { max-height: min(52vh, 32rem); overflow-y: auto; overscroll-behavior: contain; padding: 0 .75rem .5rem; scrollbar-width: thin; }
            .document-index-group { border-top: 1px solid var(--index-border); padding: .375rem 0; }
            .document-index-group-toggle { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: .375rem; width: 100%; padding: .4rem; text-align: start; font-weight: 600; cursor: pointer; border-radius: .375rem; }
            .document-index-group-toggle[aria-expanded="true"] .fi-icon { rotate: 90deg; }
            .document-index-items { display: grid; gap: .125rem; margin: 0; padding: 0; list-style: none; }
            .document-index-card { display: flex; align-items: center; border-radius: .5rem; border-inline-start: 3px solid transparent; }
            .document-index-card:hover, .document-index-card:focus-within, .document-index-group-toggle:hover { background: var(--index-hover); }
            .document-index-card[data-active="true"] { background: var(--index-active); border-inline-start-color: var(--index-accent); }
            .document-index-link { flex: 1; min-width: 0; display: flex; align-items: center; justify-content: space-between; gap: .35rem; padding: .45rem .45rem .45rem .55rem; text-align: start; cursor: pointer; border-radius: .375rem; }
            .document-index-card[data-active="true"] .document-index-link:not(:has([data-status]:not([data-status=""])))::after {
                content: ''; flex: none; width: .375rem; height: .375rem; border-radius: 50%; background: var(--index-accent);
            }
            .document-index-item-text { min-width: 0; display: grid; gap: .125rem; }
            .document-index-tag { font-weight: 600; overflow-wrap: anywhere; }
            .document-index-description { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .document-index-status { flex: none; color: var(--index-accent); border: 1px solid currentColor; border-radius: .375rem; padding: .05rem .3rem; font-size: .625rem; }
            .document-index-status[data-status="added"] { color: var(--success-600); }
            .document-index-status[data-status="deleted"] { color: var(--danger-600); }
            .dark .document-index-status[data-status="added"] { color: var(--success-400); }
            .dark .document-index-status[data-status="deleted"] { color: var(--danger-400); }
            .document-index-comments { display: flex; flex-shrink: 0; gap: .4rem; padding-inline-end: .4rem; }
            .document-index :is(.document-index-link, .document-index-group-toggle, .document-index-filters button):focus-visible { outline: 2px solid var(--index-accent); outline-offset: -2px; }
            .document-index-empty { padding: .75rem .375rem; }
            .document-index-footer { border-top: 1px solid var(--index-border); text-align: center; }
            .document-index-footer strong { font-weight: 600; overflow-wrap: anywhere; }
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
            @include('filament.pages.partials.document-validation-summary', [
                'validationErrors' => $this->validationErrors,
                'validationWarnings' => $this->validationWarnings,
                'locateValidationIssues' => true,
                'validationMessages' => $errors->get('document'),
            ])
        @endif

        <div class="document-index-mobile">
            <x-filament::button color="gray" outlined icon="heroicon-o-list-bullet" x-on:click="$dispatch('open-modal', { id: 'document-index-mobile' })">
                Sommaire
            </x-filament::button>
        </div>

        <main class="document-structure" x-ref="structure" aria-label="Structure du document">
            <div x-cloak x-show="query.trim() && searchItems.length === 0" style="margin-bottom: 1rem;">
                <x-filament::section heading="Aucun équipement trouvé" description="Essayez un autre tag ou une autre description.">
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
            @include('filament.pages.partials.document-navigation', ['navigationId' => 'desktop'])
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

<x-filament-panels::page>
    @include('filament.pages.partials.rubric-revision-styles')
    @if (method_exists($this, 'saveDocument'))
        {{-- L'avertissement porte sur le document ; les commentaires sont déjà enregistrés séparément. --}}
        <div hidden wire:poll.60s="refreshDocumentStatus"
             x-data="{ baseline: JSON.stringify($wire.data), deletionBaseline: JSON.stringify($wire.revisionDeleted) }"
             x-on:document-saved.window="baseline = JSON.stringify($wire.data); deletionBaseline = JSON.stringify($wire.revisionDeleted)"
             x-on:focus.window="$wire.refreshDocumentStatus()"
             x-on:beforeunload.window="if (baseline !== JSON.stringify($wire.data) || deletionBaseline !== JSON.stringify($wire.revisionDeleted)) { $event.preventDefault(); $event.returnValue = ''; }"
             x-on:livewire:navigate.window="if ((baseline !== JSON.stringify($wire.data) || deletionBaseline !== JSON.stringify($wire.revisionDeleted)) &amp;&amp; ! window.confirm(@js(__('Des modifications ne sont pas enregistrées. Quitter sans sauvegarder ?')))) { $event.preventDefault(); }">
        </div>
    @endif
    {{-- Le filtre ne modifie jamais l'état du formulaire : les cartes restent montées. --}}
    <div x-data="@include('filament.pages.partials.document-navigation-state')" x-on:form-validation-error.window="query = ''"
        x-bind:data-document-view="viewMode" @if (method_exists($this, 'saveDocument') && ! $this->canEdit) data-document-read-only @endif
        x-on:input="syncEquipmentIdentity($event.target)"
        x-on:document-validation-focus.window="focusValidationIssue($event.detail)" class="document-workspace">
        <style>
            .document-workspace {
                --document-surface: white;
                --document-border: var(--gray-200);
                --document-muted: var(--gray-600);
                --document-accent: var(--primary-700);
                --document-active: color-mix(in srgb, var(--primary-500) 12%, transparent);
                display: grid; gap: 1.25rem 1.5rem; align-items: start;
            }
            .dark .document-workspace {
                --document-surface: var(--gray-900);
                --document-border: var(--gray-800);
                --document-muted: var(--gray-400);
                --document-accent: var(--primary-400);
            }
            .document-validation-summary { grid-column: 1 / -1; }
            .document-structure { min-width: 0; }
            .document-view-toolbar { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
            .document-view-switch { display: inline-flex; gap: .125rem; padding: .125rem; border: 1px solid var(--document-border); border-radius: .625rem; background: var(--document-surface); }
            .document-view-switch button { display: inline-flex; align-items: center; gap: .375rem; padding: .4rem .7rem; border-radius: .5rem; font-size: .875rem; cursor: pointer; }
            .document-view-switch button .fi-icon { width: 1rem; height: 1rem; }
            .document-view-switch button[aria-pressed=true] { color: var(--document-accent); background: var(--document-active); }
            .document-view-switch button:focus-visible { outline: 2px solid var(--document-accent); outline-offset: -2px; }
            .document-focus-heading {
                display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1rem;
                padding: 1rem; margin-bottom: .875rem; border: 1px solid var(--document-border);
                border-radius: .875rem; background: var(--document-surface); scroll-margin-top: 6rem;
            }
            .document-focus-title { flex: 1 1 16rem; min-width: 0; }
            .document-focus-title p, .document-focus-controls { color: var(--document-muted); font-size: .8125rem; }
            .document-focus-title h2 { font-size: 1.25rem; font-weight: 600; overflow-wrap: anywhere; scroll-margin-top: 7rem; }
            .document-focus-controls { display: flex; align-items: center; gap: .625rem; white-space: nowrap; font-variant-numeric: tabular-nums; }
            .document-focus-controls .fi-icon-btn { border: 1px solid var(--document-border); border-radius: .5rem; }
            .document-focus-empty { margin-bottom: 1rem; }
            .document-workspace[data-document-view=equipment] [data-document-section-card] { background: transparent; box-shadow: none; }
            .document-workspace[data-document-view=equipment] [data-document-section-card] > .fi-fo-builder-item-content { padding: 0; border: 0; }
            .document-workspace[data-document-view=equipment] :is(
                [data-document-section-card] > .fi-fo-builder-item-header,
                [data-document-equipment-list] > .fi-fo-repeater-actions,
                [data-document-equipment-list] > .fi-fo-repeater-add,
                .document-structure .fi-fo-builder:not(.fi-fo-builder .fi-fo-builder) > :is(.fi-fo-builder-block-picker, .fi-fo-builder-actions)
            ) { display: none; }
            .document-workspace[data-document-view=equipment][data-document-read-only] .document-equipment-target
                > .fi-fo-repeater-item-content > .fi-sc > .fi-grid-col:has(> .fi-sc-component > .fi-fo-field
                    :is([data-document-validation-field$=":tag"], [data-document-validation-field$=":description"])):not(:has([data-revision=modified])) { display: none; }
            .document-workspace[data-document-view=equipment] .document-equipment-target > .fi-fo-repeater-item-header
                > .fi-fo-repeater-item-header-label:not(:has([data-equipment-status])) { visibility: hidden; }
            .document-index-desktop { display: none; }
            .document-index {
                --index-surface: var(--document-surface);
                --index-border: var(--document-border);
                --index-muted: var(--document-muted);
                --index-hover: var(--gray-50);
                --index-accent: var(--document-accent);
                --index-active: var(--document-active);
                overflow: hidden;
                border: 1px solid var(--index-border);
                border-radius: .875rem;
                background: var(--index-surface);
                font-size: .875rem;
            }
            .dark .document-index {
                --index-hover: var(--gray-800);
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
            .document-workspace[data-document-view=document] .document-equipment-highlight { outline: 2px solid #d97706; outline-offset: 3px; border-radius: .75rem; }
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

        <div class="document-view-toolbar">
            <div class="document-view-switch" role="group" aria-label="{{ __('Vue du formulaire') }}">
                <button type="button" aria-controls="document-structure" x-bind:aria-pressed="viewMode === 'document'" x-on:click="showView('document')">
                    <x-filament::icon icon="heroicon-o-document-text" aria-hidden="true" /> {{ __('Document') }}
                </button>
                <button type="button" aria-controls="document-structure" x-bind:aria-pressed="viewMode === 'equipment'" x-on:click="showView('equipment')">
                    <x-filament::icon icon="heroicon-o-square-3-stack-3d" aria-hidden="true" /> {{ __('Équipement') }}
                </button>
            </div>
            <x-filament::button class="document-index-mobile" color="gray" outlined icon="heroicon-o-list-bullet" x-on:click="$dispatch('open-modal', { id: 'document-index-mobile' })">
                {{ __('Sommaire') }}
            </x-filament::button>
        </div>

        <main id="document-structure" class="document-structure" aria-label="{{ __('Structure du document') }}">
            <header class="document-focus-heading" x-cloak x-show="viewMode === 'equipment' && activeItem">
                <div class="document-focus-title">
                    <p x-text="activeItem?.sectionLabel"></p>
                    <h2 x-ref="equipmentHeading" x-text="[activeItem?.tag || @js(__('Nouvel équipement')), activeItem?.description].filter(Boolean).join(' — ')"></h2>
                </div>
                <div class="document-focus-controls" role="group" aria-label="{{ __('Parcourir les équipements') }}">
                    <x-filament::icon-button color="gray" icon="heroicon-m-chevron-left" label="{{ __('Équipement précédent') }}" tooltip="{{ __('Équipement précédent') }}"
                        x-bind:disabled="!adjacentItem(-1)" x-on:click="move(-1)" />
                    <span role="status" x-text="@js(__(':position sur :total')).replace(':position', activePosition + 1).replace(':total', matchingItems.length)"></span>
                    <x-filament::icon-button color="gray" icon="heroicon-m-chevron-right" label="{{ __('Équipement suivant') }}" tooltip="{{ __('Équipement suivant') }}"
                        x-bind:disabled="!adjacentItem(1)" x-on:click="move(1)" />
                </div>
            </header>
            <div class="document-focus-empty" x-cloak x-show="viewMode === 'equipment' && !activeItem">
                <x-filament::section>
                    <p x-text="!items.length ? @js(__('Aucun équipement dans ce document.')) : @js(__('Aucun équipement ne correspond aux filtres.'))"></p>
                    <x-filament::button class="mt-3" color="gray" outlined x-show="items.length" x-on:click="query = ''; changesOnly = false">
                        {{ __('Réinitialiser les filtres') }}
                    </x-filament::button>
                </x-filament::section>
            </div>
            <div x-cloak x-show="viewMode === 'document' && query.trim() && searchItems.length === 0" style="margin-bottom: 1rem;">
                <x-filament::section heading="{{ __('Aucun équipement trouvé') }}" description="{{ __('Essayez un autre tag ou une autre description.') }}">
                    <x-filament::button color="gray" outlined x-on:click="query = ''">{{ __('Tout afficher') }}</x-filament::button>
                </x-filament::section>
            </div>
            <form wire:submit="validateDocument" x-ref="structure"
                @if (method_exists($this, 'saveDocument'))
                    x-on:click="if ($event.target.closest('[data-document-rubric-picker] .fi-fo-builder-block-picker > .fi-dropdown-trigger')) $wire.refreshDocumentStatus()"
                @endif
            >
                {{ $this->form }}
                <div style="margin-top: 1.5rem;">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="validateDocument">
                        {{ method_exists($this, 'saveDocument') ? __('Vérifier le contenu') : __('Vérifier le formulaire sans enregistrer') }}
                    </x-filament::button>
                </div>
            </form>
        </main>

        <aside class="document-index-desktop" x-ref="desktopIndex" aria-label="{{ __('Sommaire du document') }}">
            @include('filament.pages.partials.document-navigation', ['navigationId' => 'desktop'])
        </aside>

        <x-filament::modal id="document-index-mobile" slide-over width="sm" heading="{{ __('Sommaire') }}" icon="heroicon-o-list-bullet">
            @include('filament.pages.partials.document-navigation', ['navigationId' => 'mobile'])
        </x-filament::modal>
        <x-filament::modal id="document-comments" slide-over width="lg" :heading="__('Commentaires — :title', ['title' => $this->commentTarget['title'] ?? ''])" icon="heroicon-o-chat-bubble-left-right">
            @if ($this->commentTarget)
                @include('filament.pages.partials.document-comments')
            @endif
        </x-filament::modal>
    </div>
</x-filament-panels::page>

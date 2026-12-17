<nav class="document-index" aria-label="{{ __('Index des équipements') }}">
    <header class="document-index-header">
        @if ($navigationId === 'desktop')
            <h2><x-filament::icon icon="heroicon-o-list-bullet" aria-hidden="true" /> {{ __('Sommaire') }}</h2>
        @endif
        <span class="document-index-count" role="status" x-text="(items.length > 1 ? @js(__(':count équipements')) : @js(__(':count équipement'))).replace(':count', matchingItems.length === items.length ? items.length : matchingItems.length + ' / ' + items.length)"></span>
    </header>

    <div class="document-index-controls">
        <label for="document-tag-{{ $navigationId }}" class="sr-only">{{ __('Rechercher un tag ou une description') }}</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input id="document-tag-{{ $navigationId }}" type="search" placeholder="{{ __('Rechercher un tag ou une description') }}"
                x-model.debounce.200ms="query" x-on:keydown.escape.stop="query = ''" autocomplete="off" />
        </x-filament::input.wrapper>

        <div class="document-index-toolbar">
            <div class="document-index-filters" role="group" aria-label="{{ __('Filtrer le sommaire') }}">
                <button type="button" x-bind:aria-pressed="!changesOnly" x-on:click="changesOnly = false">{{ __('Tous') }}</button>
                <button type="button" x-bind:aria-pressed="changesOnly" x-on:click="changesOnly = true">{{ __('Modifiés') }}</button>
            </div>
            <div class="document-index-fold" role="group" aria-label="{{ __('Ouvrir ou fermer les sections du sommaire') }}">
                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-chevron-double-up"
                    label="{{ __('Tout replier dans le sommaire') }}" tooltip="{{ __('Tout replier') }}"
                    x-bind:disabled="!groups.some(group => isGroupOpen(group.key))" x-on:click="collapseGroups()" />
                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-chevron-double-down"
                    label="{{ __('Tout déplier dans le sommaire') }}" tooltip="{{ __('Tout déplier') }}"
                    x-bind:disabled="!groups.some(group => !isGroupOpen(group.key))" x-on:click="collapsedGroups = []" />
            </div>
        </div>
    </div>

    <div class="document-index-list">
        <template x-for="section in groups" :key="section.key">
            <div class="document-index-group">
                <h3>
                    <button type="button" class="document-index-group-toggle" x-bind:aria-expanded="isGroupOpen(section.key)"
                        x-bind:aria-controls="'document-index-{{ $navigationId }}-' + section.key" x-on:click="toggleGroup(section.key)">
                        <x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />
                        <span x-text="section.label"></span>
                        <span class="document-index-count" x-text="section.items.length"></span>
                    </button>
                </h3>
                <ul class="document-index-items" x-show="isGroupOpen(section.key)" x-bind:id="'document-index-{{ $navigationId }}-' + section.key">
                    <template x-for="item in section.items" :key="item.key">
                        <li class="document-index-card" x-bind:data-active="activeKey === item.key">
                            <button type="button" class="document-index-link" x-bind:data-index-key="item.key"
                                x-bind:aria-current="activeKey === item.key ? 'true' : null"
                                x-bind:aria-controls="'document-equipment-' + item.key" x-on:click="navigate(item.key)">
                                <span class="document-index-item-text">
                                    <span class="document-index-tag" x-text="item.tag || @js(__('Nouvel équipement'))"></span>
                                    <span class="document-index-description" x-show="item.description" x-text="item.description" x-bind:title="item.description"></span>
                                </span>
                                <span class="document-index-status" x-show="item.status" x-bind:data-status="item.status"
                                    x-text="item.status === 'added' ? @js(__('Ajouté')) : item.status === 'deleted' ? @js(__('Supprimé')) : @js(__('Modifié'))"></span>
                            </button>
                            <div class="document-index-comments" x-show="item.openComments || item.resolvedComments">
                                <span x-show="item.openComments > 0">
                                    <x-filament::icon-button size="xs" color="warning" icon="heroicon-o-chat-bubble-left-ellipsis"
                                        x-on:click="navigate(item.key); $wire.openEquipmentComments(item.key, 'open')"
                                        data-discussion-label="{{ __(':count discussions ouvertes') }}"
                                        x-bind:aria-label="$el.dataset.discussionLabel.replace(':count', item.openComments)" tooltip="{{ __('Discussions ouvertes') }}">
                                        <x-slot name="badge"><x-filament::badge size="xs" color="warning"><span x-text="item.openComments"></span></x-filament::badge></x-slot>
                                    </x-filament::icon-button>
                                </span>
                                <span x-show="item.resolvedComments > 0">
                                    <x-filament::icon-button size="xs" color="success" icon="heroicon-o-clipboard-document-check"
                                        x-on:click="navigate(item.key); $wire.openEquipmentComments(item.key, 'resolved')"
                                        data-discussion-label="{{ __(':count discussions résolues') }}"
                                        x-bind:aria-label="$el.dataset.discussionLabel.replace(':count', item.resolvedComments)" tooltip="{{ __('Discussions résolues') }}">
                                        <x-slot name="badge"><x-filament::badge size="xs" color="success"><span x-text="item.resolvedComments"></span></x-filament::badge></x-slot>
                                    </x-filament::icon-button>
                                </span>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
        </template>

        <p class="document-index-empty" x-cloak x-show="!matchingItems.length"
            x-text="!items.length ? @js(__('Aucun équipement dans ce document.')) : !searchItems.length ? @js(__('Aucun équipement ne correspond à la recherche.')) : @js(__('Aucun équipement modifié dans cette sélection.'))"></p>
    </div>

    <footer class="document-index-footer" x-cloak x-show="viewMode === 'document' && matchingItems.length">
        <x-filament::icon-button color="gray" icon="heroicon-m-arrow-up" label="{{ __('Équipement précédent') }}" tooltip="{{ __('Équipement précédent') }}"
            x-bind:disabled="!adjacentItem(-1)" x-on:click="move(-1, $el.closest('.document-index'))" />
        <span x-show="activePosition >= 0">
            <strong x-text="activeItem?.tag || @js(__('Nouvel équipement'))"></strong>
            <span class="document-index-count" x-text="' · ' + @js(__(':position sur :total')).replace(':position', activePosition + 1).replace(':total', matchingItems.length)"></span>
        </span>
        <x-filament::icon-button color="gray" icon="heroicon-m-arrow-down" label="{{ __('Équipement suivant') }}" tooltip="{{ __('Équipement suivant') }}"
            x-bind:disabled="!adjacentItem(1)" x-on:click="move(1, $el.closest('.document-index'))" />
    </footer>
</nav>

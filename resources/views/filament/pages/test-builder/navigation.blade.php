<nav class="tb-navigation" aria-label="{{ __('Index des équipements') }}">
    <div class="tb-outline-heading">
        @if ($navigationId === 'desktop')
            <h2>{{ __('Sommaire') }}</h2>
        @endif
        <x-filament::dropdown placement="bottom-start" width="xs" class="tb-equipment-add">
            <x-slot name="trigger">
                <button type="button" class="tb-icon-button" aria-label="{{ __('Ajouter un équipement') }}" title="{{ __('Ajouter un équipement') }}">
                    <x-filament::icon icon="heroicon-o-plus" />
                </button>
            </x-slot>
            <x-filament::dropdown.list>
                <template x-for="section in sections.filter(section => section.canAddEquipment)" :key="section.key">
                    <x-filament::dropdown.list.item x-on:click="addEquipment(section.key); close()" x-text="section.label" />
                </template>
                <x-filament::dropdown.list.item icon="heroicon-o-rectangle-group" x-on:click="manageSections(); close()">
                    {{ __('Gérer les sections') }}
                </x-filament::dropdown.list.item>
            </x-filament::dropdown.list>
        </x-filament::dropdown>
    </div>

    <div class="tb-search-heading">
        <label for="document-tag-{{ $navigationId }}">{{ __('Rechercher un équipement') }}</label>
        <button type="button" x-cloak x-show="query.trim()" x-on:click="query = ''" aria-label="{{ __('Effacer la recherche') }}">{{ __('Effacer') }}</button>
    </div>
    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
        <x-filament::input id="document-tag-{{ $navigationId }}" type="search" placeholder="{{ __('Ex. XV-101') }}" x-model.debounce.180ms="query" autocomplete="off" />
    </x-filament::input.wrapper>

    <div class="tb-tree">
        <template x-for="section in filteredSections" :key="section.key">
            <div>
                <button type="button" class="tb-tree-section" x-on:click="selectSection(section.key)"
                    :aria-current="mode === 'focused' && sectionKey === section.key && !equipmentKey ? 'true' : null">
                    <span x-text="section.label"></span>
                </button>

                <div class="tb-tree-items">
                    <template x-for="item in section.equipment" :key="item.key">
                        <div class="tb-tree-item" :data-selected="equipmentKey === item.key" :data-deleted="item.deleted">
                            <button type="button" class="tb-tree-equipment"
                                :aria-current="equipmentKey === item.key ? 'true' : null" :aria-controls="'document-equipment-' + item.key"
                                x-on:click="selectEquipment(section.key, item.key)">
                                <span class="tb-tree-text">
                                    <span x-text="item.tag || @js(__('Nouvel équipement'))"></span>
                                    <small x-show="item.description" x-text="item.description"></small>
                                </span>
                                <x-filament::icon icon="heroicon-o-check" x-show="equipmentKey === item.key" />
                                <x-filament::icon icon="heroicon-m-chevron-right" x-show="equipmentKey !== item.key" />
                            </button>
                            <div class="tb-tree-comments" x-show="item.open || item.resolved" x-cloak>
                                <button type="button" x-show="item.open"
                                    x-on:click="selectEquipment(section.key, item.key, true); $wire.openEquipmentComments(item.key, 'open')"
                                    :aria-label="item.open + ' discussions ouvertes'" title="{{ __('Discussions ouvertes') }}">
                                    <x-filament::icon icon="heroicon-o-chat-bubble-left" />
                                    <span x-text="item.open"></span>
                                </button>
                                <button type="button" x-show="item.resolved"
                                    x-on:click="selectEquipment(section.key, item.key, true); $wire.openEquipmentComments(item.key, 'resolved')"
                                    :aria-label="item.resolved + ' discussions résolues'" title="{{ __('Discussions résolues') }}">
                                    <x-filament::icon icon="heroicon-o-check-circle" />
                                    <span x-text="item.resolved"></span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <p x-show="!filteredSections.length" x-cloak role="status" x-text="query.trim() ? 'Aucun équipement correspondant.' : 'Ajoutez une section pour commencer.'"></p>
    </div>
</nav>

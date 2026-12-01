{{-- Les composants Filament partagent le même filtre dans le panneau et le tiroir mobile. --}}
<nav aria-label="Index des équipements" style="display: grid; gap: 1rem;">
    <div>
        <label for="document-tag-{{ $navigationId }}" class="fi-fo-field-label" style="display: block; margin-bottom: .5rem;">Rechercher un tag</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input id="document-tag-{{ $navigationId }}" type="search" placeholder="Ex. XV-101" x-model.debounce.200ms="query" autocomplete="off" />
        </x-filament::input.wrapper>
    </div>
    <div style="display: flex; align-items: center; justify-content: space-between; gap: .5rem;">
        <x-filament::badge color="gray"><span x-text="matchingItems.length + ' / ' + items.length + ' équipements'" role="status" aria-live="polite"></span></x-filament::badge>
        <x-filament::button size="sm" color="gray" outlined x-bind:disabled="!query.trim()" x-on:click="query = ''">Tout afficher</x-filament::button>
    </div>
    <div class="document-index-list">
        <template x-for="section in groups" :key="section.key">
            <div style="display: grid; gap: .375rem;">
                <h3 style="font-weight: 600; font-size: .875rem;" x-text="section.label"></h3>
                <template x-for="item in section.items" :key="item.key">
                    {{-- Actions sœurs du lien pour garder des boutons indépendants dans la même carte. --}}
                    <div class="document-index-card" :data-active="activeKey === item.key">
                    <button type="button" class="document-index-link" :aria-current="activeKey === item.key ? 'true' : 'false'" :aria-controls="'document-equipment-' + item.key" x-on:click="navigate(item.key)">
                        <span style="font-weight: 600;" x-text="item.tag || 'Nouvel équipement'"></span>
                        <span class="document-index-description" x-text="item.description" :title="item.description"></span>
                    </button>
                    <div class="document-index-comments" x-cloak x-show="item.openComments || item.resolvedComments">
                        <span x-show="item.openComments > 0">
                            <x-filament::button size="xs" color="warning" outlined icon="heroicon-o-chat-bubble-left-ellipsis" x-on:click.stop="navigate(item.key); $wire.openEquipmentComments(item.key, 'open')" x-bind:aria-label="item.openComments + ' discussions ouvertes'" title="Discussions ouvertes">
                                <span x-text="item.openComments"></span>
                            </x-filament::button>
                        </span>
                        <span x-show="item.resolvedComments > 0">
                            <x-filament::button size="xs" color="success" outlined icon="heroicon-o-clipboard-document-check" x-on:click.stop="navigate(item.key); $wire.openEquipmentComments(item.key, 'resolved')" x-bind:aria-label="item.resolvedComments + ' discussions résolues'" title="Discussions résolues">
                                <span x-text="item.resolvedComments"></span>
                            </x-filament::button>
                        </span>
                    </div>
                    </div>
                </template>
            </div>
        </template>
        <p x-cloak x-show="!matchingItems.length" style="font-size: .875rem; opacity: .7;" x-text="items.length ? 'Aucun tag correspondant.' : 'Ajoutez un équipement pour le retrouver ici.'"></p>
    </div>
</nav>

<header class="tb-commandbar tb-card">
    <div class="tb-brand">
        @if (filament()->getCurrentOrDefaultPanel())
            <x-filament::dropdown placement="bottom-start" width="xs" class="tb-app-nav">
                <x-slot name="trigger">
                    <button type="button" class="tb-app-trigger" aria-label="{{ __('Navigation de l’application') }}">
                        <x-filament::icon icon="heroicon-o-squares-2x2" />
                        <x-filament::icon icon="heroicon-m-chevron-down" />
                    </button>
                </x-slot>

                @foreach (filament()->getNavigation() as $group)
                    <x-filament::dropdown.list :aria-label="$group->getLabel()">
                        @if ($group->getLabel())
                            <div class="tb-nav-label">{{ $group->getLabel() }}</div>
                        @endif
                        @foreach ($group->getItems() as $item)
                            <x-filament::dropdown.list.item tag="a" :href="$item->getUrl()" :icon="$item->getIcon()"
                                :aria-current="$item->isActive() ? 'page' : null">
                                {{ $item->getLabel() }}
                            </x-filament::dropdown.list.item>
                            @foreach ($item->getChildItems() as $child)
                                <x-filament::dropdown.list.item tag="a" :href="$child->getUrl()" :icon="$child->getIcon()"
                                    :aria-current="$child->isActive() ? 'page' : null">
                                    {{ $child->getLabel() }}
                                </x-filament::dropdown.list.item>
                            @endforeach
                        @endforeach
                    </x-filament::dropdown.list>
                @endforeach
                @if (filament()->auth()->check() && filament()->hasUserMenu())
                    <form method="post" action="{{ filament()->getLogoutUrl() }}">
                        @csrf
                        <x-filament::dropdown.list.item type="submit" icon="heroicon-o-arrow-right-start-on-rectangle">
                            {{ __('Se déconnecter') }}
                        </x-filament::dropdown.list.item>
                    </form>
                @endif
            </x-filament::dropdown>
        @endif
        <h1>{{ __('Test Builder') }}</h1>
    </div>

    <div class="tb-view-switch" role="group" aria-label="{{ __('Mode d’affichage') }}">
        <button type="button" :aria-pressed="mode === 'focused'" x-on:click="showMode('focused')">
            <x-filament::icon icon="heroicon-o-view-columns" /> {{ __('Équipement') }}
        </button>
        <button type="button" :aria-pressed="mode === 'document'" x-on:click="showMode('document')">
            <x-filament::icon icon="heroicon-o-document-text" /> {{ __('Document complet') }}
        </button>
    </div>

    <div class="tb-commands">
        <x-filament::button class="tb-mobile-outline" size="sm" color="gray" outlined icon="heroicon-o-list-bullet"
            x-on:click="$dispatch('open-modal', { id: 'document-index-mobile' })">
            {{ __('Sommaire') }}
        </x-filament::button>
        @foreach ($this->getCachedHeaderActions() as $action)
            {{ $action }}
        @endforeach
        <button type="submit" form="test-builder-form" class="fi-btn tb-verify" wire:loading.attr="disabled" wire:target="validateDocument">
            <x-filament::icon icon="heroicon-o-check" />
            {{ __('Vérifier le formulaire') }}
        </button>
    </div>
</header>

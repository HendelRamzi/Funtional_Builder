@auth
    <x-filament::dropdown placement="bottom-end">
        <x-slot name="trigger">
            <x-filament::button type="button" color="gray" size="sm" icon="heroicon-o-language" :aria-label="__('Langue de l’interface')">
                {{ strtoupper(\App\Http\InterfaceLocale::current()->value) }}
            </x-filament::button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach (\App\Http\InterfaceLocale::cases() as $locale)
                @php($current = \App\Http\InterfaceLocale::current() === $locale)
                <form method="POST" action="{{ route('filament.admin.preferences.language') }}">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $locale->value }}">
                    <x-filament::dropdown.list.item type="submit" :icon="$current ? 'heroicon-m-check' : null" :aria-current="$current ? 'true' : null" :lang="$locale->value">
                        {{ $locale->label() }}
                    </x-filament::dropdown.list.item>
                </form>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endauth

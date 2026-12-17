<x-filament-panels::page>
    <x-filament::section :heading="__('Langue préférée')" :description="__('Choisissez la langue utilisée pour votre compte sur tous vos appareils.')" icon="heroicon-o-language">
        <form method="POST" action="{{ route('filament.admin.preferences.language') }}" style="display: grid; gap: 1rem; max-width: 22rem;">
            @csrf
            <label for="preferred-language">{{ __('Langue') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('locale')">
                <x-filament::input.select id="preferred-language" name="locale" required>
                    @foreach (\App\Http\InterfaceLocale::cases() as $locale)
                        <option value="{{ $locale->value }}" lang="{{ $locale->value }}" @selected(\App\Http\InterfaceLocale::current() === $locale)>
                            {{ $locale->label() }}
                        </option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @error('locale') <p role="alert">{{ $message }}</p> @enderror
            <div><x-filament::button type="submit">{{ __('Enregistrer') }}</x-filament::button></div>
        </form>
    </x-filament::section>
</x-filament-panels::page>

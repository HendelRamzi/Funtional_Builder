<x-filament-panels::page>
    {{-- Le prototype ne possède volontairement aucune action de persistance. --}}
    <form wire:submit="validateDocument">
        {{ $this->form }}

        <div style="margin-top: 1.5rem">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="validateDocument">
                {{ __('Vérifier le formulaire sans enregistrer') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>

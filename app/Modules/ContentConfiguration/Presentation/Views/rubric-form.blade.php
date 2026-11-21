{{-- Le composant n’enregistre aucun document : il émet seulement le contenu validé. --}}
<div>
    <form wire:submit="submit">
        {{ $this->form }}
        <div style="margin-top: 1rem">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="submit">
                Valider la rubrique
            </x-filament::button>
        </div>
    </form>
    <x-filament-actions::modals />
</div>

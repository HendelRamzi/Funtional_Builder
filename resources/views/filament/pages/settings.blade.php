<x-filament-panels::page>
    <x-filament::section heading="Rubriques" icon="heroicon-o-list-bullet">
        <div class="grid gap-3 justify-items-start">
            @if ($this->hasRubrics())
                <x-filament::button tag="a" :href="\App\Filament\Pages\RubricCatalogueOrder::getUrl()" icon="heroicon-o-bars-arrow-up">
                    Ordonner les rubriques
                </x-filament::button>
            @else
                <x-filament::button color="gray" disabled icon="heroicon-o-bars-arrow-up">
                    Ordonner les rubriques
                </x-filament::button>
            @endif
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Définissez l’ordre commun des rubriques dans le catalogue et le menu « Ajouter une rubrique ».
            </p>
        </div>
    </x-filament::section>
</x-filament-panels::page>

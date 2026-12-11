<x-filament-panels::page>
    @php
        $settings = [
            [
                'title' => 'Ordonner les rubriques',
                'description' => 'Définissez l’ordre commun du catalogue et du menu « Ajouter une rubrique ».',
                'icon' => 'heroicon-o-bars-arrow-up',
                'url' => $this->hasRubrics() ? \App\Filament\Pages\RubricCatalogueOrder::getUrl() : null,
            ],
            [
                'title' => 'Temporizadores',
                'description' => 'Personnalisez le texte du retard d’activation des alarmes.',
                'icon' => 'heroicon-o-clock',
                'url' => \App\Filament\Pages\Temporizadores::getUrl(),
            ],
        ];
    @endphp

    <style>
        .settings-category > h2 {
            margin-block-end: 1rem;
            font-size: 1.25rem;
            font-weight: 600;
        }

        .settings-actions {
            display: grid;
            gap: .75rem;
        }

        .settings-action {
            display: block;
            border-radius: .75rem;
        }

        .settings-action:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 3px;
        }

        .settings-action[aria-disabled='true'] {
            opacity: .6;
        }

        a.settings-action:hover .fi-section {
            background-color: color-mix(in srgb, currentColor 3%, var(--gray-50));
        }

        .dark a.settings-action:hover .fi-section {
            background-color: var(--gray-800);
        }

        .settings-action .settings-action-chevron {
            width: 1rem;
            height: 1rem;
            color: var(--gray-500);
        }
    </style>

    <section class="settings-category" aria-labelledby="settings-rubrics">
        <h2 id="settings-rubrics">Rubriques</h2>

        <div class="settings-actions">
            @foreach ($settings as $setting)
                @php($tag = $setting['url'] ? 'a' : 'div')
                <{{ $tag }} class="settings-action"
                    @if ($setting['url'])
                        href="{{ $setting['url'] }}"
                    @else
                        role="link" aria-disabled="true"
                    @endif
                >
                    <x-filament::section
                        :heading="$setting['title']"
                        heading-tag="h3"
                        :description="$setting['description']"
                        :icon="$setting['icon']"
                        compact
                    >
                        <x-slot name="afterHeader">
                            <x-filament::icon icon="heroicon-m-chevron-right" class="settings-action-chevron" aria-hidden="true" />
                        </x-slot>
                    </x-filament::section>
                </{{ $tag }}>
            @endforeach
        </div>
    </section>
</x-filament-panels::page>

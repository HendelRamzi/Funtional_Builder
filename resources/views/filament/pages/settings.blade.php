<x-filament-panels::page>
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

    @php($categories = $settings ? [$category => $settings] : [])
    @isset($preferences)
        @php($categories[__('Préférences personnelles')] = [$preferences])
    @endisset

    @foreach ($categories as $heading => $rows)
    <section class="settings-category" aria-labelledby="settings-category-{{ $loop->index }}">
        <h2 id="settings-category-{{ $loop->index }}">{{ $heading }}</h2>

        <div class="settings-actions">
            @foreach ($rows as $setting)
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
    @endforeach
</x-filament-panels::page>

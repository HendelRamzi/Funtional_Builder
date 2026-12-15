<div style="display: grid; gap: 1rem;">
    @if ($warnings !== [])
        <x-filament::section heading="Éléments à vérifier" compact>
            <ul style="max-height: 12rem; overflow: auto; padding-inline-start: 1.25rem; list-style: disc;">
                @foreach ($warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    <x-filament::section heading="État du formulaire" compact>
        <pre tabindex="0" aria-label="JSON du formulaire" style="max-height: 55vh; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere;">{{ $json }}</pre>
    </x-filament::section>
</div>

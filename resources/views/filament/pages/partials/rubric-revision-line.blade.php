@if ($status === 'deleted' && $parentDeleted)
    <del data-revision="deleted">{{ $original ?? $text }}</del>
@else
    <span class="rubric-revision-line" data-revision="{{ $status }}">
        @if ($status === 'modified')
            <x-filament::badge color="warning" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">Modifié</x-filament::badge>
            <span class="rubric-revision-comparison">
                <span>
                    <small>Ancienne valeur</small>
                    <del>{{ $original }}</del>
                </span>
                <x-filament::icon icon="heroicon-m-arrow-right" aria-hidden="true" />
                <span>
                    <small>Nouvelle valeur</small>
                    <span>{{ $text }}</span>
                </span>
            </span>
        @elseif ($status === 'deleted')
            <del>{{ $original ?? $text }}</del>
            <x-filament::badge color="danger" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">Supprimé</x-filament::badge>
        @else
            <span>{{ $text }}</span>
            <x-filament::badge color="success" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">Ajouté</x-filament::badge>
        @endif
    </span>
@endif

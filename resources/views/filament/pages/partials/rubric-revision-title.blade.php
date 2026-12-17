<span class="rubric-revision-title" @if ($equipment ?? false) data-equipment-status="{{ $status }}" @else data-rubric-status="{{ $status }}" @endif data-revision="{{ $status }}">
    <span @unless ($equipment ?? false) data-rubric-title @endunless>
        @if ($status === 'deleted')
            <del>{{ $title }}</del>
        @else
            {{ $title }}
        @endif
    </span>
    <x-filament::badge :color="$status === 'deleted' ? 'danger' : 'success'" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">
        {{ $status === 'deleted' ? (($equipment ?? false) ? __('Supprimé') : __('Supprimée')) : __('Ajouté') }}
    </x-filament::badge>
</span>

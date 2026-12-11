<span class="rubric-revision-title" @if ($equipment ?? false) data-equipment-status="{{ $status }}" @else data-rubric-status="{{ $status }}" @endif data-revision="{{ $status }}">
    @if ($equipment ?? false)
        <span>{{ $title }}</span>
    @else
        <span data-rubric-title>
            @if ($status === 'deleted')
                <del>{{ $title }}</del>
            @else
                {{ $title }}
            @endif
        </span>
    @endif
    <x-filament::badge :color="$status === 'deleted' ? 'danger' : 'success'" size="sm">
        {{ $status === 'deleted' ? 'Supprimée' : 'Ajouté' }}
    </x-filament::badge>
</span>

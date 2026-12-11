<span class="rubric-revision-title" data-rubric-status="{{ $status }}" data-revision="{{ $status }}">
    <span data-rubric-title>
        @if ($status === 'deleted')
            <del>{{ $title }}</del>
        @else
            {{ $title }}
        @endif
    </span>
    <x-filament::badge :color="$status === 'deleted' ? 'danger' : 'success'" size="sm">
        {{ $status === 'deleted' ? 'Supprimée' : 'Ajouté' }}
    </x-filament::badge>
</span>

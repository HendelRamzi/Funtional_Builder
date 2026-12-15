<ul style="padding-inline-start: 1.25rem; list-style: disc; margin-block: .25rem;">
    @foreach ($items as $item)
        <li>
            {{ $item['text'] ?? implode(' – ', array_filter([$item['code'] ?? null, $item['value'] ?? null, $item['description'] ?? null], fn ($value) => filled($value))) }}
            @if (filled($item['delay'] ?? null))
                ({{ $item['delay'] }} s)
            @endif
            @if (! empty($item['children']))
                @include('filament.pages.partials.word-import-tree-items', ['items' => $item['children']])
            @endif
        </li>
    @endforeach
</ul>

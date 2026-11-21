{{-- Le texte reste échappé ; l’indentation suit la hiérarchie réelle des données. --}}
<ul style="list-style: {{ $level === 1 ? 'disc' : 'circle' }}; padding-inline-start: 1.5rem; margin: .25rem 0 .5rem">
    @foreach ($items as $item)
        <li style="{{ ! ($item['show_bullet'] ?? true) ? 'list-style: none; ' : '' }}{{ ($item['_revision'] ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($item['_revision'] ?? '') === 'added' ? 'color: #dc2626' : '') }}">
            <strong>{{ $item['text'] ?? '' }}</strong>
            @if (! empty($item['children']) && $level < 6)
                @include('filament.pages.partials.document-nested-list', ['items' => $item['children'], 'level' => $level + 1])
            @endif
        </li>
    @endforeach
</ul>

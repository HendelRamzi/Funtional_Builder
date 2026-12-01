{{-- Le texte reste échappé ; l’indentation suit la hiérarchie réelle des données. --}}
<ul style="display: grid; gap: .375rem; list-style: {{ $level === 1 ? 'disc' : 'circle' }}; padding-inline-start: 1.5rem; margin: {{ $level === 1 ? '0' : '.5rem 0 .25rem' }};">
    @foreach ($items as $item)
        @php
            $tracked = $tracking ?? false;
            $itemDeleted = ($parentDeleted ?? false) || ($tracked && isset($this->revisionDeleted[$item['_tracking_id'] ?? '']));
            $original = $tracked ? ($this->revisionReference[$item['_tracking_id'] ?? '']['text'] ?? null) : null;
        @endphp
        <li style="{{ ! ($item['show_bullet'] ?? true) ? 'list-style: none; ' : '' }}{{ ($item['_revision'] ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($item['_revision'] ?? '') === 'added' ? 'color: #dc2626' : '') }}">
            <span>{{ $tracked ? \App\Filament\Support\PrototypeRevisions::line($this, $item, $item['text'] ?? '', $original, $itemDeleted) : ($item['text'] ?? '') }}</span>
            @if (! empty($item['children']) && $level < 6)
                @include('filament.pages.partials.document-nested-list', ['items' => $item['children'], 'level' => $level + 1, 'tracking' => $tracked, 'parentDeleted' => $itemDeleted])
            @endif
        </li>
    @endforeach
</ul>

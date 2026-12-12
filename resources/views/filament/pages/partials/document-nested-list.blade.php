{{-- Le texte reste échappé ; l’indentation suit la hiérarchie réelle des données. --}}
<ul style="display: grid; gap: .375rem; list-style: {{ $level === 1 ? 'disc' : 'circle' }}; padding-inline-start: 1.5rem; margin: {{ $level === 1 ? '0' : '.5rem 0 .25rem' }};">
    @foreach ($items as $item)
        @php
            $tracked = $tracking ?? false;
            $itemDeleted = ($parentDeleted ?? false) || ($tracked && isset($this->revisionDeleted[$item['_tracking_id'] ?? '']));
            $hasChildren = ! empty($item['children']) && $level < 6;
            $original = $tracked ? ($this->revisionReference[$item['_tracking_id'] ?? '']['text'] ?? null) : null;
            $legacyStatus = $tracked ? null : ($item['_revision'] ?? null);
        @endphp
        <li @class(['rubric-deleted-branch' => $tracked && $this->showRevisionChanges && $itemDeleted && ! ($parentDeleted ?? false) && $hasChildren]) style="{{ ! ($item['show_bullet'] ?? true) ? 'list-style: none; ' : '' }}{{ $legacyStatus === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : ($legacyStatus === 'added' ? 'color: #dc2626' : '') }}">
            <span>{{ $tracked ? \App\Filament\Support\PrototypeRevisions::rubricLine($this, $item, $item['text'] ?? '', $original, $parentDeleted ?? false, $rubricAdded ?? false) : ($item['text'] ?? '') }}</span>
            @if ($hasChildren)
                @include('filament.pages.partials.document-nested-list', ['items' => $item['children'], 'level' => $level + 1, 'tracking' => $tracked, 'parentDeleted' => $itemDeleted])
            @endif
        </li>
    @endforeach
</ul>

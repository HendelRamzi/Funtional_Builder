{{-- Aperçu de lecture : toutes les valeurs saisies restent échappées par Blade. --}}
<div style="font-size: .875rem; line-height: 1.7; text-align: start; {{ ($_revision ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($_revision ?? '') === 'added' ? 'color: #dc2626' : '') }}">
    @if (isset($alarms))
        {{-- Ponctuation imposée : le retard ne s’affiche que lorsqu’il est renseigné. --}}
        <ul style="list-style: disc; padding-inline-start: 1.5rem; margin: .5rem 0">
            @forelse ($alarms as $alarm)
                <li>{{ ($alarm['code'] ?? '') . ' – ' . ($alarm['value'] ?? '') . ' %' . (filled($alarm['delay'] ?? null) ? ', activada despues de ' . $alarm['delay'] . ' s.' : '') }}</li>
            @empty
                <li>Aucune alarme sélectionnée.</li>
            @endforelse
        </ul>
    @else
    @forelse ($content ?? [] as $block)
        @php
            $type = $block['type'] ?? '';
            $values = $block['data'] ?? [];
        @endphp
        <div data-content-revision="{{ $values['_revision'] ?? 'unchanged' }}" style="{{ ($values['_revision'] ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($values['_revision'] ?? '') === 'added' ? 'color: #dc2626' : '') }}">
        @if ($type === 'paragraph')
            <p style="margin: .5rem 0; white-space: pre-line">{{ $values['text'] ?? '' }}</p>
        @elseif ($type === 'heading')
            <p style="margin: .75rem 0 .25rem"><strong>{{ $values['text'] ?? '' }}</strong></p>
        @elseif ($type === 'nested_list')
            @include('filament.pages.partials.document-nested-list', ['items' => $values['items'] ?? [], 'level' => 1])
        @elseif (in_array($type, ['bullet_list', 'numbered_list']))
            @if ($type === 'numbered_list')
                <ol style="list-style: decimal; padding-inline-start: 1.5rem; margin: .5rem 0">
                    @foreach ($values['items'] ?? [] as $item)
                        <li style="{{ ($item['_revision'] ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($item['_revision'] ?? '') === 'added' ? 'color: #dc2626' : '') }}">{{ $item['text'] ?? '' }}</li>
                    @endforeach
                </ol>
            @else
                <ul style="list-style: disc; padding-inline-start: 1.5rem; margin: .5rem 0">
                    @foreach ($values['items'] ?? [] as $item)
                        <li style="{{ ($item['_revision'] ?? '') === 'deleted' ? 'color: #dc2626; text-decoration: line-through' : (($item['_revision'] ?? '') === 'added' ? 'color: #dc2626' : '') }}">
                            {{ $item['text'] ?? '' }}
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
        </div>
    @empty
        <p>Rubrique vide — cliquer pour ajouter du contenu.</p>
    @endforelse
    @endif
</div>

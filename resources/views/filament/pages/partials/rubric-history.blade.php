<div class="rubric-history">
    <style>
        .rubric-history {
            --history-surface: var(--gray-50);
            --history-border: var(--gray-200);
            --history-muted: var(--gray-600);
            --history-accent: var(--primary-600);
            font-size: .875rem;
        }
        .dark .rubric-history {
            --history-surface: var(--gray-900);
            --history-border: var(--gray-800);
            --history-muted: var(--gray-400);
            --history-accent: var(--primary-400);
        }
        .rubric-history-context { margin-bottom: 1rem; font-size: .875rem; font-weight: 500; }
        .rubric-history-timeline { display: grid; gap: .75rem; border-inline-start: 1px solid var(--history-border); margin-inline-start: .375rem; padding-inline-start: 1rem; }
        .rubric-history-event { position: relative; border: 1px solid var(--history-border); border-radius: .75rem; background: var(--history-surface); }
        .rubric-history-event::before { content: ''; position: absolute; inset-inline-start: -1.25rem; top: 1.275rem; width: .45rem; height: .45rem; border-radius: 50%; background: var(--history-accent); }
        .rubric-history-summary { display: flex; padding: .8rem .85rem; gap: .5rem; justify-content: space-between; align-items: flex-start; cursor: pointer; list-style: none; }
        .rubric-history-summary::-webkit-details-marker { display: none; }
        .rubric-history-summary > .fi-icon { width: 1rem; height: 1rem; flex: none; color: var(--history-muted); margin-top: .2rem; }
        .rubric-history-event[open] .rubric-history-summary > .fi-icon { rotate: 90deg; }
        .rubric-history-heading { display: flex; align-items: center; flex-wrap: wrap; gap: .4rem; }
        .rubric-history-meta { color: var(--history-muted); font-size: .75rem; margin-top: .3rem; }
        .rubric-history-changes { border-top: 1px solid var(--history-border); padding: 0 .85rem; }
        .rubric-history-change { padding: .75rem 0; overflow-wrap: anywhere; }
        .rubric-history-change + .rubric-history-change { border-top: 1px solid var(--history-border); }
        .rubric-history-change h4 { font-weight: 500; }
        .rubric-history-field { margin-top: .45rem; }
        .rubric-history-field > dt, .rubric-history-value small { color: var(--history-muted); font-size: .75rem; }
        .rubric-history-values { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .25rem; }
        .rubric-history-value { flex: 1 1 9rem; min-width: 0; border-radius: .375rem; padding: .4rem .55rem; background: color-mix(in srgb, var(--history-border) 50%, transparent); }
        .rubric-history-value[data-side="after"] { background: color-mix(in srgb, var(--history-accent) 10%, transparent); }
        .rubric-history-value span { display: block; white-space: pre-wrap; }
        .rubric-history-pagination { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-top: 1rem; }
    </style>
    @php
        $operations = [
            'added' => [__('Ajout'), 'success'],
            'modified' => [__('Modification'), 'warning'],
            'deleted' => [__('Suppression'), 'danger'],
            'restored' => ['Restauration', 'success'],
            'moved' => [__('Déplacement'), 'gray'],
        ];
    @endphp

    @if ($events->isEmpty())
        <p class="rubric-history-meta">{{ __('Aucune action enregistrée pour cette rubrique.') }}</p>
    @else
        <ol class="rubric-history-timeline">
            @foreach ($events as $event)
                @php([$label, $color] = $operations[$event['operation']] ?? [__('Mise à jour'), 'gray'])
                <li wire:key="rubric-history-event-{{ $event['id'] }}">
                    <details class="rubric-history-event" @if ($loop->first) open @endif>
                        <summary class="rubric-history-summary">
                            <div>
                                <div class="rubric-history-heading">
                                    <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                                    <span>{{ $event['author'] }}</span>
                                </div>
                                <p class="rubric-history-meta">
                                    {{ __('Révision') }} {{ $event['revision'] }}
                                    @if ($event['date'])
                                        · <time datetime="{{ $event['date']->toIso8601String() }}">{{ $event['date']->format(__('d/m/Y à H:i T')) }}</time>
                                    @endif
                                    @if ($event['importedFile'])
                                        · {{ $event['importedFile'] }}
                                    @endif
                                </p>
                            </div>
                            <x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />
                        </summary>
                        @if ($event['changes'] !== [])
                            <ul class="rubric-history-changes">
                                @foreach ($event['changes'] as $change)
                                    <li class="rubric-history-change">
                                        <div class="rubric-history-heading">
                                            <h4>{{ $change['label'] }}</h4>
                                            @if ($change['operation'] !== $event['operation'])
                                                <x-filament::badge size="xs" :color="$operations[$change['operation']][1]">{{ $operations[$change['operation']][0] }}</x-filament::badge>
                                            @endif
                                        </div>
                                        @if ($change['fields'] !== [])
                                            <dl>
                                                @foreach ($change['fields'] as $field)
                                                    <div class="rubric-history-field">
                                                        <dt>{{ $field['label'] }}</dt>
                                                        <dd class="rubric-history-values">
                                                            @if ($field['before'] !== null)
                                                                <div class="rubric-history-value"><small>{{ __('Avant') }}</small><span>{{ $field['before'] === '' ? __('Vide') : $field['before'] }}</span></div>
                                                            @endif
                                                            @if ($field['after'] !== null)
                                                                <div class="rubric-history-value" data-side="after"><small>{{ __('Après') }}</small><span>{{ $field['after'] === '' ? __('Vide') : $field['after'] }}</span></div>
                                                            @endif
                                                        </dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="rubric-history-meta rubric-history-change" style="padding-inline: .85rem;">{{ __('Aucun détail de contenu disponible pour cette action.') }}</p>
                        @endif
                    </details>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($events->currentPage() > 1 || $events->hasMorePages())
        <nav class="rubric-history-pagination" aria-label="{{ __('Pages de l’historique') }}">
            <x-filament::button size="sm" color="gray" outlined icon="heroicon-m-chevron-left"
                :disabled="$events->onFirstPage()" wire:click="previousPage('rubricHistoryPage')">{{ __('Précédent') }}</x-filament::button>
            <span class="rubric-history-meta">Page {{ $events->currentPage() }}</span>
            <x-filament::button size="sm" color="gray" outlined
                :disabled="! $events->hasMorePages()" wire:click="nextPage('rubricHistoryPage')">{{ __('Suivant') }}</x-filament::button>
        </nav>
    @endif
</div>

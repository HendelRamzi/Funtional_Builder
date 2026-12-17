<x-filament-panels::page>
    @php
        $review = $this->reviewData();
        $groups = $this->reviewGroups($review['changes']);
        $actions = collect($this->getCachedHeaderActions())->filter(fn ($action) => $action->isVisible());
        $counts = ['added' => 0, 'modified' => 0, 'deleted' => 0];
        foreach ($groups as $group) {
            foreach ($group['counts'] as $operation => $count) {
                $counts[$operation] += $count;
            }
        }
        $operations = [
            'added' => [__('Ajouts'), __('Ajouté'), __('ajout'), __('ajouts'), 'success'],
            'modified' => [__('Modifications'), __('Modifié'), __('modification'), __('modifications'), 'warning'],
            'deleted' => [__('Suppressions'), __('Supprimé'), __('suppression'), __('suppressions'), 'danger'],
        ];
        $events = ['submitted' => __('Envoyée'), 'approved' => __('Approuvée'), 'rejected' => __('Refusée'), 'cancelled' => __('Retirée'), 'reassigned' => __('Réaffectée')];
    @endphp
    <style>
        .request-review-header,
        .request-review {
            --review-muted: var(--gray-600);
            --review-border: var(--gray-200);
            --review-surface: white;
            --review-hover: var(--gray-50);
        }
        .dark .request-review-header,
        .dark .request-review {
            --review-muted: var(--gray-400);
            --review-border: var(--gray-800);
            --review-surface: var(--gray-900);
            --review-hover: var(--gray-800);
        }
        .request-review-header { padding-bottom: 1.25rem; border-bottom: 1px solid var(--review-border); }
        .request-review-heading { margin-top: .65rem; display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .75rem; }
        .request-review-header > p { margin-top: .35rem; color: var(--review-muted); overflow-wrap: anywhere; }
        .request-review { display: grid; align-items: start; gap: 1.25rem; }
        .request-review > *, .request-review-rail > * { min-width: 0; }
        .request-review-rail, .request-review-groups, .request-review-actions { display: grid; gap: .875rem; }
        .request-review-rail { align-content: start; }
        .request-review h2 { font-size: 1rem; font-weight: 650; }
        .request-review-filters { display: flex; flex-wrap: wrap; gap: .45rem; margin-bottom: 1rem; }
        .request-review-filter { display: inline-flex; gap: .45rem; align-items: center; padding: .36rem .65rem; border: 1px solid var(--review-border); border-radius: .5rem; font-size: .8125rem; cursor: pointer; }
        .request-review-filter[aria-pressed="true"], .request-review-filter:hover { background: var(--review-hover); }
        .request-review-filter[aria-pressed="true"] { border-color: var(--review-muted); font-weight: 600; }
        .request-review-filter:focus-visible, .request-review-group summary:focus-visible { outline: 2px solid var(--primary-500); outline-offset: -2px; }
        .request-review-filter span { color: var(--review-muted); font-variant-numeric: tabular-nums; }
        .request-review-group { border: 1px solid var(--review-border); border-radius: .65rem; background: var(--review-surface); }
        .request-review-group summary { display: flex; gap: .7rem; align-items: center; padding: .7rem .85rem; cursor: pointer; list-style: none; border-radius: .65rem; }
        .request-review-group summary::-webkit-details-marker { display: none; }
        .request-review-group summary:hover { background: var(--review-hover); }
        .request-review-group summary > .fi-icon { width: 1rem; height: 1rem; flex: none; color: var(--review-muted); }
        .request-review-group[open] summary > .fi-icon { rotate: 90deg; }
        .request-review-equipment { flex: 1; min-width: 0; overflow-wrap: anywhere; }
        .request-review-equipment strong { font-weight: 650; }
        .request-review-equipment small, .request-review-muted { display: block; color: var(--review-muted); font-size: .75rem; }
        .request-review-badges { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .25rem; }
        .request-review-group-body { border-top: 1px solid var(--review-border); padding: 0 .85rem; }
        .request-review-scope { display: grid; gap: .45rem; padding: .7rem 0; }
        .request-review-scope + .request-review-scope { border-top: 1px solid var(--review-border); }
        .request-review-scope h3 { font-weight: 600; font-size: .875rem; overflow-wrap: anywhere; }
        .request-review-change { display: flex; flex-wrap: wrap; gap: .4rem .65rem; justify-content: space-between; align-items: start; padding: .45rem .65rem; border-radius: .4rem; border-inline-start: 2px solid var(--change-tint); background: color-mix(in srgb, var(--change-tint) 9%, transparent); }
        .request-review-change[data-operation="added"] { --change-tint: var(--success-500); --change-ink: var(--success-800); }
        .request-review-change[data-operation="deleted"] { --change-tint: var(--danger-500); --change-ink: var(--danger-800); }
        .request-review-change[data-operation="modified"] { --change-tint: var(--warning-500); --change-ink: var(--gray-900); }
        .dark .request-review-change[data-operation="added"] { --change-ink: var(--success-300); }
        .dark .request-review-change[data-operation="deleted"] { --change-ink: var(--danger-300); }
        .dark .request-review-change[data-operation="modified"] { --change-ink: var(--gray-100); }
        .request-review-values { flex: 1 1 12rem; min-width: 0; display: grid; gap: .35rem; color: var(--change-ink); font-size: .875rem; }
        .request-review-values p, .request-review-values del, .request-review-message { white-space: pre-wrap; overflow-wrap: anywhere; }
        .request-review-values[data-comparison] { grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .5rem; }
        .request-review-person { display: flex; align-items: center; gap: .6rem; padding-top: .75rem; margin-top: .875rem; border-top: 1px solid var(--review-border); }
        .request-review-avatar { display: grid; place-items: center; border-radius: 50%; width: 2rem; height: 2rem; flex: none; background: var(--review-hover); font-weight: 600; }
        .request-review-actions > .fi-btn { width: 100%; }
        .request-review-withdraw { display: flex; justify-content: center; padding-top: .6rem; }
        .request-review-actions > .fi-btn + .request-review-withdraw { border-top: 1px solid var(--review-border); margin-top: .15rem; }
        .request-review-timeline { display: grid; gap: .65rem; }
        .request-review-timeline li { border-inline-start: 2px solid var(--review-border); padding-inline-start: .65rem; }
        .request-review-timeline strong { font-weight: 600; }
        @media (min-width: 64rem) {
            .request-review { grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); }
            .request-review-rail { position: sticky; top: 5.5rem; }
        }
    </style>

    @error('request')<x-filament::badge color="danger" role="alert">{{ $message }}</x-filament::badge>@enderror
    @error('document')<x-filament::badge color="danger" role="alert">{{ $message }}</x-filament::badge>@enderror

    <div class="request-review">
        <x-filament::section heading="{{ __('Changements de la révision') }}">
            @if ($groups === [])
                <p class="request-review-muted">{{ __('Aucune différence avec la référence.') }}</p>
            @else
                <div x-data="{ filter: 'all' }">
                    <div class="request-review-filters" role="group" aria-label="{{ __('Filtrer les changements') }}">
                        <button type="button" class="request-review-filter" x-bind:aria-pressed="filter === 'all'" x-on:click="filter = 'all'">
                            {{ __('Tous') }} <span>{{ array_sum($counts) }}</span>
                        </button>
                        @foreach ($counts as $operation => $count)
                            @if ($count > 0)
                                <button type="button" class="request-review-filter" x-bind:aria-pressed="filter === @js($operation)" x-on:click="filter = @js($operation)">
                                    {{ $operations[$operation][0] }} <span>{{ $count }}</span>
                                </button>
                            @endif
                        @endforeach
                    </div>

                    <div class="request-review-groups">
                        @foreach ($groups as $key => $group)
                            @php($groupOperations = array_keys(array_filter($group['counts'])))
                            <details open class="request-review-group" wire:key="review-group-{{ $key }}"
                                x-show="filter === 'all' || @js($groupOperations).includes(filter)">
                                <summary>
                                    <x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />
                                    <div class="request-review-equipment">
                                        <strong>{{ $group['title'] }}</strong>
                                        @if ($group['section'])
                                            <small>{{ $group['section'] }}</small>
                                        @endif
                                    </div>
                                    <div class="request-review-badges">
                                        @foreach ($groupOperations as $operation)
                                            @php($count = $group['counts'][$operation])
                                            <span x-show="filter === 'all' || filter === @js($operation)">
                                                <x-filament::badge size="sm" :color="$operations[$operation][4]">
                                                    {{ $count }} {{ $operations[$operation][$count === 1 ? 2 : 3] }}
                                                </x-filament::badge>
                                            </span>
                                        @endforeach
                                    </div>
                                </summary>
                                <div class="request-review-group-body">
                                    @foreach ($group['scopes'] as $scope => $changes)
                                        @php($scopeOperations = array_values(array_unique(array_column($changes, 'operation'))))
                                        <section class="request-review-scope" x-show="filter === 'all' || @js($scopeOperations).includes(filter)">
                                            <h3>{{ $scope }}</h3>
                                            @foreach ($changes as $change)
                                                <div class="request-review-change" data-operation="{{ $change['operation'] }}" wire:key="review-change-{{ $change['id'] }}"
                                                    x-show="filter === 'all' || filter === @js($change['operation'])">
                                                    <div class="request-review-values" @if ($change['operation'] === 'modified') data-comparison @endif>
                                                        @if ($change['operation'] === 'modified')
                                                            <div>
                                                                <small class="request-review-muted">{{ __('Avant') }}</small>
                                                                <p>{{ $change['before'] === '' ? __('Vide') : $change['before'] }}</p>
                                                            </div>
                                                            <div>
                                                                <small class="request-review-muted">{{ __('Après') }}</small>
                                                                <p>{{ $change['after'] === '' ? __('Vide') : $change['after'] }}</p>
                                                            </div>
                                                        @elseif ($change['operation'] === 'deleted')
                                                            <del>{{ $change['before'] === '' ? __('Vide') : $change['before'] }}</del>
                                                        @else
                                                            <p>{{ $change['after'] === '' ? __('Vide') : $change['after'] }}</p>
                                                        @endif
                                                    </div>
                                                    <x-filament::badge size="sm" :color="$operations[$change['operation']][4]">
                                                        {{ $operations[$change['operation']][1] }}
                                                    </x-filament::badge>
                                                </div>
                                            @endforeach
                                        </section>
                                    @endforeach
                                </div>
                            </details>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-filament::section>

        <aside class="request-review-rail" aria-label="{{ __('Détails et décision') }}">
            <x-filament::section heading="{{ __('Motif de la demande') }}">
                <p class="request-review-message">{{ $this->record->message ?: 'Aucun message joint.' }}</p>
                <div class="request-review-person">
                    <span class="request-review-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($this->record->requester->name, 0, 1)) }}</span>
                    <div>
                        <strong>{{ $this->record->requester->name }}</strong>
                        <time class="request-review-muted" datetime="{{ $this->record->submitted_at->toIso8601String() }}">
                            {{ $this->record->submitted_at->format(__('d/m/Y à H:i')) }}
                        </time>
                    </div>
                </div>
            </x-filament::section>

            @if ($actions->isNotEmpty())
                <x-filament::section heading="{{ __('Décision') }}">
                    <div class="request-review-actions">
                        @foreach ($actions as $action)
                            @if ($action->getName() === 'cancel')
                                <div class="request-review-withdraw">{{ $action }}</div>
                            @else
                                {{ $action }}
                            @endif
                        @endforeach
                    </div>
                </x-filament::section>
            @elseif (filled($this->record->decision_message))
                <x-filament::section heading="{{ __('Décision') }}">
                    <p class="request-review-message">{{ $this->record->decision_message }}</p>
                </x-filament::section>
            @endif

            @if ($this->record->events->isNotEmpty())
                <x-filament::section heading="{{ __('Historique de la requête') }}" collapsible collapsed>
                    <ol class="request-review-timeline">
                        @foreach ($this->record->events as $event)
                            <li>
                                <strong>{{ $events[$event->event] ?? $event->event }}</strong>
                                <time class="request-review-muted" datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format(__('d/m/Y à H:i')) }}</time>
                                @if ($event->comment)
                                    <p class="request-review-message">{{ $event->comment }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-filament::section>
            @endif
        </aside>
    </div>
</x-filament-panels::page>

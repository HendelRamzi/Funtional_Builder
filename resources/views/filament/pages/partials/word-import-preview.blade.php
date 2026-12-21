<div class="word-review" x-data
    x-on:word-import-review-line.window="$nextTick(() => {
        const panel = $refs.importText;
        const line = panel?.querySelector('#word-review-line-' + $event.detail.line);
        if (!line) return;
        line.querySelector('button')?.focus({ preventScroll: true });
        panel.scrollTop += line.getBoundingClientRect().top - panel.getBoundingClientRect().top - (panel.clientHeight - line.offsetHeight) / 2;
    })"
    x-on:word-import-reveal-destination.window="$nextTick(() => {
        const panel = $refs.importTree;
        const target = panel?.querySelector('[data-word-review-destination]');
        if (!target) return;

        for (let branch = target.parentElement.closest('details'); branch; branch = branch.parentElement.closest('details')) {
            branch.open = true;
        }

        const panelBounds = panel.getBoundingClientRect();
        const targetBounds = target.getBoundingClientRect();
        if (targetBounds.top >= panelBounds.top && targetBounds.bottom <= panelBounds.bottom) return;

        panel.scrollTo({
            top: panel.scrollTop + targetBounds.top - panelBounds.top - Math.max(0, (panel.clientHeight - targetBounds.height) / 2),
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
        });
    })">
    <style>
        .word-review {
            --wr-surface: var(--gray-50);
            --wr-header: white;
            --wr-border: var(--gray-200);
            --wr-muted: var(--gray-500);
            --wr-ink: var(--gray-900);
            --wr-accent: var(--primary-500);
            --wr-selection: color-mix(in srgb, var(--wr-accent) 15%, transparent);
            --wr-pending: var(--warning-600);
            --wr-pending-surface: color-mix(in srgb, var(--warning-400) 10%, transparent);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr));
            gap: 1rem;
            color: var(--wr-ink);
        }

        .dark .word-review {
            --wr-surface: var(--gray-900);
            --wr-header: var(--gray-800);
            --wr-border: var(--gray-700);
            --wr-muted: var(--gray-400);
            --wr-ink: var(--gray-100);
            --wr-selection: color-mix(in srgb, var(--wr-accent) 20%, transparent);
            --wr-pending: var(--warning-400);
            --wr-pending-surface: color-mix(in srgb, var(--warning-400) 12%, transparent);
        }

        .word-review-panel {
            min-width: 0;
            overflow: hidden;
            border: 1px solid var(--wr-border);
            border-radius: .875rem;
            background: var(--wr-surface);
        }

        .word-review-heading {
            display: flex;
            align-items: center;
            gap: .625rem;
            padding: .875rem 1rem;
            border-bottom: 1px solid var(--wr-border);
            background: var(--wr-header);
            font-weight: 600;
        }

        .word-review-heading .fi-icon, .word-review-tree .fi-icon { width: 1.125rem; height: 1.125rem; flex: none; }
        .word-review-controls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-inline-start: auto; }
        .word-review-scroll { max-height: 46vh; min-height: 14rem; overflow: auto; padding: .5rem; scrollbar-gutter: stable; }
        .word-review-lines { list-style: none; padding: 0; margin: 0; }
        .word-review-line { display: grid; grid-template-columns: 2.5rem minmax(0, 1fr); align-items: center; border-inline-start: 2px solid transparent; border-radius: .375rem; }
        .word-review-line[data-selected], .word-review-node[data-selected] { background: var(--wr-selection); }
        .word-review-line[data-selected] { border-inline-start-color: var(--wr-accent); }
        .word-review-line[data-pending] { border-inline-start-color: var(--wr-pending); }
        .word-review-line[data-pending]:hover, .word-review-line[data-pending][data-selected] { background: var(--wr-pending-surface); }
        .word-review-number { padding-inline-start: .5rem; color: var(--wr-muted); font: .75rem ui-monospace, monospace; font-variant-numeric: tabular-nums; }
        .word-review-text { padding: .45rem .5rem; padding-inline-start: calc(.5rem + var(--wr-indent) * .55rem); overflow-wrap: anywhere; }
        .word-review-original { white-space: pre-line; }
        .word-review-text[data-structure] { font-weight: 550; }
        .word-review-pick { display: flex; justify-content: space-between; align-items: center; gap: .5rem; width: 100%; text-align: start; border-radius: .25rem; cursor: pointer; }
        .word-review-pick:hover > span:first-child { text-decoration: underline; text-underline-offset: .2em; }
        .word-review-pending-label { flex: none; padding: .1rem .4rem; border-radius: .375rem; color: var(--wr-pending); background: var(--wr-pending-surface); font-size: .6875rem; font-weight: 500; white-space: nowrap; }
        .word-review-pick:focus-visible { outline: 2px solid var(--wr-accent); outline-offset: 3px; }
        .word-review-tree { padding: .25rem .4rem; overflow-wrap: anywhere; font-size: .875rem; }
        .word-review-node { display: flex; align-items: baseline; gap: .45rem; border-radius: .375rem; padding: .35rem .45rem; font-weight: 550; cursor: pointer; list-style: none; }
        .word-review-node::-webkit-details-marker { display: none; }
        .word-review-node .fi-icon { transform: translateY(.15rem); color: var(--wr-muted); }
        .word-review-tree details[open] > .word-review-node .fi-icon { rotate: 90deg; }
        .word-review-children { margin-inline-start: .95rem; padding-inline-start: .65rem; border-inline-start: 1px solid var(--wr-border); }
        .word-review-content { padding: .25rem .45rem; color: var(--wr-muted); }
        .word-review-content[data-selected] { color: var(--wr-ink); background: var(--wr-selection); border-radius: .375rem; }
    </style>
    <section class="word-review-panel" aria-label="{{ __('Texte Word') }}">
        <div class="word-review-heading">
            <x-filament::icon icon="heroicon-o-document" aria-hidden="true" />
            <h3>{{ __('Texte Word') }}</h3>
            <div class="word-review-controls" aria-live="polite">
                @if ($pending !== [])
                    <x-filament::badge color="warning">{{ __(':count à vérifier', ['count' => count($pending)]) }}</x-filament::badge>
                    <x-filament::icon-button type="button" color="gray" size="sm" icon="heroicon-m-arrow-right"
                        label="{{ __('Aller au prochain élément à vérifier') }}" tooltip="{{ __('Prochain élément à vérifier') }}"
                        wire:click="nextWordImportReviewLine" wire:loading.attr="disabled" />
                @endif
            </div>
        </div>
        <div class="word-review-scroll" x-ref="importText">
            <ol class="word-review-lines">
                @foreach ($lines as $index => $line)
                    @php
                        $kind = $sources[$index] ?? 'ignored';
                        $indent = match ($kind) {
                            'section' => 0,
                            'equipment' => 1,
                            'rubric', 'corrected', 'equipment_text', 'unsupported_equipment_text' => 2,
                            'ambiguous' => $line['heading'] === 3 ? 2 : 3 + min($line['depth'] ?? 0, 4),
                            default => 3 + min($line['depth'] ?? 0, 4),
                        };
                    @endphp
                    <li wire:key="word-import-line-{{ $index }}" class="word-review-line" id="word-review-line-{{ $index }}"
                        @if (isset($pending[$index]) || $kind === 'unsupported_equipment_text') data-pending @endif @if ($index === $selectedSource) data-selected @endif>
                        <span class="word-review-number" aria-hidden="true">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <div class="word-review-text" style="--wr-indent: {{ $indent }}" @if ($line['heading'] !== null) data-structure @endif>
                            @if (isset($targets[$index]))
                                <button type="button" class="word-review-pick word-review-original" wire:click="selectWordImportLine({{ $index }})" @if ($index === $selectedSource) aria-current="true" @endif>
                                    <span>{{ $line['text'] ?: __('Titre Word vide') }}</span>
                                    @if (isset($pending[$index]))
                                        <span class="word-review-pending-label">{{ __('À vérifier') }}</span>
                                    @endif
                                </button>
                            @else
                                {{ $line['text'] ?: __('Titre Word vide') }}
                                @if ($kind === 'unsupported_equipment_text')
                                    <span class="word-review-pending-label">{{ __('Le type d’équipement ne permet pas le texte direct.') }}</span>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="word-review-panel" aria-label="{{ __('Arbre de l’import') }}">
        <h3 class="word-review-heading"><x-filament::icon icon="heroicon-o-queue-list" aria-hidden="true" />{{ __('Arbre de l’import') }}</h3>
        <div class="word-review-scroll" x-ref="importTree">
            <div class="word-review-tree">
                @forelse ($sections as $section)
                    <details open>
                        <summary class="word-review-node"><x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />{{ $sectionLabels[$section['type']] ?? $section['type'] }}</summary>
                        <div class="word-review-children">
                            @foreach ($section['data']['equipments'] as $equipment)
                                @php
                                    $isEquipmentTarget = $selectedTarget !== null && $selectedTarget['section'] === $section['type']
                                        && (isset($selectedTarget['equipment'])
                                            ? $selectedTarget['equipment'] === $equipment['_tracking_id']
                                            : $selectedTarget['tag'] === $equipment['tag']);
                                    $hasRubricTarget = $isEquipmentTarget && collect($equipment['rubrics'])
                                        ->contains(fn (array $rubric): bool => (int) $rubric['data']['rubric_id'] === $selectedTarget['rubric']);
                                @endphp
                                <details open>
                                    <summary class="word-review-node" @if ($isEquipmentTarget && ! $hasRubricTarget) data-selected data-word-review-destination="equipment" @endif>
                                        <x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />
                                        <span>{{ $equipment['tag'] }}{{ filled($equipment['description']) ? ' · '.$equipment['description'] : '' }}</span>
                                    </summary>
                                    <div class="word-review-children">
                                        @foreach ($equipment['rubrics'] as $rubric)
                                            @php
                                                $rubricId = $rubric['data']['rubric_id'];
                                                $definition = $rubricDefinitions->get($rubricId);
                                                $groups = array_column($definition?->definition['groups'] ?? [], 'label', 'key');
                                                $isTarget = $isEquipmentTarget && $selectedTarget['rubric'] === (int) $rubricId;
                                                $hasGroupTarget = $isTarget && $selectedTarget['group'] !== null
                                                    && isset($rubric['data']['content'][$selectedTarget['group']]);
                                            @endphp
                                            <details open>
                                                <summary class="word-review-node" @if ($isTarget && ! $hasGroupTarget) data-selected data-word-review-destination="rubric" @endif>
                                                    <x-filament::icon icon="heroicon-m-chevron-right" aria-hidden="true" />
                                                    {{ (int) $rubricId === \App\Modules\ContentConfiguration\Domain\EquipmentText::ID
                                                        ? __(\App\Modules\ContentConfiguration\Domain\EquipmentText::LABEL)
                                                        : ($definition?->label ?? $rubric['type']) }}
                                                </summary>
                                                <div class="word-review-children">
                                                    @foreach ($rubric['data']['content'] as $group => $blocks)
                                                        <div class="word-review-content" @if ($hasGroupTarget && $selectedTarget['group'] === $group) data-selected data-word-review-destination="group" @endif>
                                                            @if (filled($groups[$group] ?? null))
                                                                <p>{{ $groups[$group] }}</p>
                                                            @endif
                                                            @foreach ($blocks as $block)
                                                                @if (array_key_exists('text', $block['data']))
                                                                    <p style="white-space: pre-line;">{{ $block['data']['text'] }}</p>
                                                                @else
                                                                    @if (filled($block['data']['unit'] ?? null))
                                                                        <p>{{ __('Unité') }} {{ $block['data']['unit'] }}</p>
                                                                    @endif
                                                                    @include('filament.pages.partials.word-import-tree-items', ['items' => $block['data']['items'] ?? $block['data']['alarms'] ?? []])
                                                                @endif
                                                            @endforeach
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endforeach
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    </details>
                @empty
                    <p class="word-review-content">{{ __('Aucune section reconnue.') }}</p>
                @endforelse
            </div>
        </div>
    </section>
</div>

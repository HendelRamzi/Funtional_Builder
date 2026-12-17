@php
    $messages = array_diff($validationMessages ?? [], array_column($validationErrors, 'message'));
    $summaryId = $validationSummaryId ?? 'document-validation';
    $validationGroups = [
        'error' => [
            'rows' => [...$validationErrors, ...array_map(fn (string $message): array => ['message' => $message], $messages)],
            'singular' => __('erreur à corriger'),
            'plural' => __('erreurs à corriger'),
            'icon' => 'heroicon-o-exclamation-circle',
        ],
        'warning' => [
            'rows' => $validationWarnings ?? [],
            'singular' => __('champ facultatif vide'),
            'plural' => __('champs facultatifs vides'),
            'icon' => 'heroicon-o-information-circle',
        ],
    ];
@endphp

@if ($validationGroups['error']['rows'] !== [] || $validationGroups['warning']['rows'] !== [])
    <div class="document-validation-summary">
        <style>
            .document-validation-summary { display: grid; gap: .75rem; }
            .document-validation-card {
                --validation-color: var(--danger-700);
                --validation-border: var(--danger-500);
                padding: .875rem 1rem;
                border: 1px solid color-mix(in srgb, var(--validation-border) 52%, transparent);
                border-radius: .75rem;
                background: color-mix(in srgb, var(--validation-border) 5%, var(--gray-50));
                color: var(--validation-color);
            }
            .document-validation-card[data-severity="warning"] {
                --validation-color: var(--warning-700);
                --validation-border: var(--warning-500);
            }
            .dark .document-validation-card {
                --validation-color: var(--danger-400);
                background: color-mix(in srgb, var(--validation-border) 6%, var(--gray-900));
            }
            .dark .document-validation-card[data-severity="warning"] { --validation-color: var(--warning-400); }
            .document-validation-heading { display: flex; align-items: center; gap: .5rem; font-size: .9375rem; font-weight: 600; }
            .document-validation-heading h2 { color: var(--gray-950); }
            .dark .document-validation-heading h2 { color: var(--gray-50); }
            .document-validation-heading .fi-icon { inline-size: 1.25rem; block-size: 1.25rem; flex-shrink: 0; }
            .document-validation-card ul { margin-block-start: .5rem; }
            .document-validation-row {
                display: flex;
                flex-wrap: wrap;
                align-items: baseline;
                justify-content: space-between;
                gap: .25rem 1rem;
                padding-block-start: .5rem;
                border-block-start: 1px solid color-mix(in srgb, var(--validation-border) 20%, transparent);
                font-size: .875rem;
                overflow-wrap: anywhere;
            }
            .document-validation-row + .document-validation-row { margin-block-start: .5rem; }
            .document-validation-detail { display: block; margin-block-start: .2rem; font-size: .75rem; }
        </style>

        @foreach ($validationGroups as $severity => $group)
            @if ($group['rows'] !== [])
                <section class="document-validation-card" data-severity="{{ $severity }}"
                    role="{{ $severity === 'error' ? 'alert' : 'status' }}" aria-labelledby="{{ $summaryId }}-{{ $severity }}">
                    <div class="document-validation-heading">
                        <x-filament::icon :icon="$group['icon']" aria-hidden="true" />
                        <h2 id="{{ $summaryId }}-{{ $severity }}">{{ count($group['rows']) }} {{ count($group['rows']) === 1 ? $group['singular'] : $group['plural'] }}</h2>
                    </div>
                    <ul>
                        @foreach ($group['rows'] as $index => $issue)
                            @php($field = implode(' / ', array_filter([$issue['rubric'] ?? null, $issue['label'] ?? null])))
                            <li class="document-validation-row">
                                <span>
                                    @if (isset($issue['tag']))
                                        <strong>{{ $issue['tag'] }}{{ $field !== '' ? ' · '.$field : '' }}</strong> —
                                    @endif
                                    {{ $issue['message'] }}
                                    @if (isset($issue['conflictingEquipment']))
                                        <small class="document-validation-detail">
                                            {{ $issue['equipmentLocation'] }} ↔ {{ $issue['conflictingEquipment'] }}
                                        </small>
                                    @endif
                                </span>
                                @if (($locateValidationIssues ?? false) && isset($issue['equipmentKey']))
                                    <x-filament::link
                                        tag="button" type="button" size="sm"
                                        :color="$severity === 'error' ? 'danger' : 'warning'"
                                        icon="heroicon-m-arrow-right" icon-position="after"
                                        wire:click="locateValidationIssue('{{ $severity }}', {{ $index }})"
                                    >
                                        {{ isset($issue['target']) ? __('Voir le champ') : __('Voir la rubrique') }}
                                    </x-filament::link>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach
    </div>
@endif

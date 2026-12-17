<div class="word-revision-comparison">
    @include('filament.pages.partials.document-validation-summary', [
        'validationErrors' => isset($plan['error']) ? [...$validationErrors, ['message' => $plan['error']]] : $validationErrors,
        'validationSummaryId' => 'word-revision-validation',
    ])
    @unless (isset($plan['error']))
        <style>
            .word-revision-comparison { display: grid; gap: .875rem; font-size: .875rem; }
            .word-revision-comparison small { color: var(--gray-500); overflow-wrap: anywhere; }
            .dark .word-revision-comparison small { color: var(--gray-400); }
            .word-revision-changes { display: grid; gap: .625rem; max-height: 48vh; overflow-y: auto; padding: .125rem .375rem .125rem .125rem; }
            .word-revision-change { border: 1px solid var(--gray-200); border-radius: .625rem; padding: .75rem; }
            .dark .word-revision-change { border-color: var(--gray-700); }
            .word-revision-change[data-operation="added"] { border-inline-start: 2px solid var(--success-500); }
            .word-revision-change[data-operation="modified"] { border-inline-start: 2px solid var(--warning-500); }
            .word-revision-change[data-operation="deleted"] { border-inline-start: 2px solid var(--danger-500); }
            .word-revision-change header { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
            .word-revision-change header strong { overflow-wrap: anywhere; }
            .word-revision-values { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .625rem; margin-block-start: .5rem; }
            .word-revision-values dd { white-space: pre-wrap; overflow-wrap: anywhere; }
            .word-revision-choice { margin-block-start: .5rem; }
        </style>

        <div>
            <strong>{{ $plan['draft'] !== null ? __('Fusion dans le brouillon :label', ['label' => $plan['draft']]) : __('Création d’une révision en brouillon') }}</strong>
            <div><small>{{ $filename }}{{ $plan['base'] !== null ? ' · '.__('Référence :label', ['label' => $plan['base']]) : '' }}</small></div>
        </div>

        @if ($protectedDeletions)
            <p>{{ __('Les passages mal reconnus protègent les sections concernées des suppressions.') }}</p>
        @endif
        @if ($warnings !== [])
            <details>
                <summary>{{ count($warnings) }} avertissement{{ count($warnings) === 1 ? '' : 's' }} du Word</summary>
                <ul>
                    @foreach ($warnings as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        @php
            $operations = ['added' => [__('Ajout'), 'success'], 'modified' => [__('Modification'), 'warning'], 'deleted' => [__('Suppression'), 'danger']];
            $display = function ($value) use (&$display): string {
                if ($value === null || $value === '') {
                    return '—';
                }
                if (is_bool($value)) {
                    return $value ? 'Oui' : 'Non';
                }
                if (! is_array($value)) {
                    return (string) $value;
                }
                $lines = [];
                foreach ($value as $key => $child) {
                    if ($child === null || $child === '' || in_array($key, ['_tracking_id', 'equipment_type_id', 'rubric_id', 'show_bullet', 'type'], true)) {
                        continue;
                    }
                    $text = $display($child);
                    if ($text !== '—') {
                        $lines[] = $text;
                    }
                }
                return $lines === [] ? '—' : implode("\n", $lines);
            };
        @endphp
        @if ($plan['changes'] === [])
            <p>{{ __('Aucun changement détecté avec les correspondances actuelles.') }}</p>
        @else
            <div class="word-revision-changes" aria-label="{{ __('Changements proposés') }}">
                @foreach ($plan['changes'] as $change)
                    <article class="word-revision-change" data-operation="{{ $change['operation'] }}" wire:key="word-revision-change-{{ $change['id'] }}">
                        <header>
                            <x-filament::badge :color="$operations[$change['operation']][1]">{{ $operations[$change['operation']][0] }}</x-filament::badge>
                            @if ($change['conflict'])
                                <x-filament::badge color="warning">{{ __('Conflit') }}</x-filament::badge>
                            @endif
                            <strong>{{ $change['label'] }}</strong>
                        </header>
                        <dl class="word-revision-values">
                            <div><dt><small>{{ __('Avant') }}</small></dt><dd>{{ $display($change['before']) }}</dd></div>
                            <div><dt><small>Word</small></dt><dd>{{ $display($change['after']) }}</dd></div>
                        </dl>
                        @if ($change['conflict'])
                            <div class="word-revision-choice">
                                <small>{{ match ($change['choice']) {
                                    'keep' => __('Valeur du brouillon conservée'),
                                    'word' => 'Valeur du Word retenue',
                                    default => __('Choisissez la valeur à retenir sous l’aperçu'),
                                } }}</small>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    @endunless
</div>

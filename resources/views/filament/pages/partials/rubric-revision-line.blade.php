@if ($status === 'deleted' && $parentDeleted)
    <del data-revision="deleted">{{ $original ?? $text }}</del>
@else
    <span class="rubric-revision-line"
        @if (empty($livePath) || $text !== $original) data-revision="{{ $status }}" @endif
        @if (! empty($livePath))
            data-live-revision-comparison
            data-original-value="{{ $original }}" data-rendered-value="{{ $text }}"
            data-saved-tooltip="{{ $tooltip }}" data-pending-tooltip="{{ __('Action non enregistrée') }}"
            x-data="{ get currentValue() { return String(this.$wire.$get(@js($livePath)) ?? ''); } }"
            x-show="currentValue !== $el.dataset.originalValue"
            x-bind:data-revision="currentValue !== $el.dataset.originalValue ? 'modified' : null"
            @if ($text === $original) style="display: none" @endif
        @endif
    >
        @if ($status === 'modified')
            @if (! empty($livePath))
                <x-filament::badge color="warning" size="sm" tabindex="0"
                    x-tooltip="{ content: () => currentValue === $el.parentElement.dataset.renderedValue
                        ? $el.parentElement.dataset.savedTooltip : $el.parentElement.dataset.pendingTooltip,
                        theme: $store.theme }">{{ __('Modifié') }}</x-filament::badge>
            @else
                <x-filament::badge color="warning" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">{{ __('Modifié') }}</x-filament::badge>
            @endif
            <span class="rubric-revision-comparison">
                <span>
                    <small>{{ __('Ancienne valeur') }}</small>
                    <del>{{ $original }}</del>
                </span>
                <x-filament::icon icon="heroicon-m-arrow-right" aria-hidden="true" />
                <span>
                    <small>{{ __('Nouvelle valeur') }}</small>
                    <span @if (! empty($livePath)) data-revision-current-value x-text="currentValue" @endif>{{ $text }}</span>
                </span>
            </span>
        @elseif ($status === 'deleted')
            <del>{{ $original ?? $text }}</del>
            <x-filament::badge color="danger" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">{{ __('Supprimé') }}</x-filament::badge>
        @else
            <span>{{ $text }}</span>
            <x-filament::badge color="success" size="sm" :tooltip="$tooltip ?? null" :tabindex="filled($tooltip ?? null) ? 0 : null">{{ __('Ajouté') }}</x-filament::badge>
        @endif
    </span>
@endif

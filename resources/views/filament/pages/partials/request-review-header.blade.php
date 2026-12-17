@php
    $status = $this->record->status;
    [$statusLabel, $statusColor] = match ($status) {
        'pending' => [__('En attente'), 'warning'],
        'approved' => [__('Approuvée'), 'success'],
        'rejected' => [__('Refusée'), 'danger'],
        'cancelled' => [__('Retirée'), 'gray'],
        default => [$status, 'gray'],
    };
@endphp

<header class="request-review-header">
    <x-filament::link :href="$this->getResource()::getUrl('index')" color="gray" icon="heroicon-m-arrow-left">
        {{ __('Requêtes') }}
    </x-filament::link>
    <div class="request-review-heading">
        <h1 class="fi-header-heading">{{ $review['heading'] ?? __('Détail de la requête') }}</h1>
        <x-filament::badge :color="$statusColor">{{ $statusLabel }}</x-filament::badge>
    </div>
    @if (filled($review['title'] ?? null) || filled($review['subtitle'] ?? null))
        <p>{{ implode(' · ', array_filter([$review['title'] ?? null, $review['subtitle'] ?? null])) }}</p>
    @endif
</header>

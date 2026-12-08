<x-filament-panels::page>
    @php($review = $this->reviewData())
    <x-filament::section :heading="$review['heading'] ?? 'Détail de la requête'" :description="$review['subtitle'].' — '.$review['title']">
        <p>{{ $this->record->message ?: 'Aucun message joint.' }}</p>
        <p>{{ $this->record->requester->name }} · {{ $this->record->submitted_at->format('d/m/Y H:i') }}</p>
        @if($this->record->decision_message)<p>{{ $this->record->decision_message }}</p>@endif
    </x-filament::section>
    @error('request')<p role="alert">{{ $message }}</p>@enderror
    @error('document')<p role="alert">{{ $message }}</p>@enderror
    @forelse($review['changes'] as $change)
        <x-filament::section :heading="$change['context']">
            @if($change['before'] !== null)<p style="color:#dc2626; text-decoration:line-through; white-space:pre-wrap;">{{ $change['before'] }}</p>@endif
            @if($change['after'] !== null)<p style="color:#dc2626; white-space:pre-wrap;">{{ $change['after'] }}</p>@endif
        </x-filament::section>
    @empty
        <x-filament::section heading="Aucune différence avec la référence" />
    @endforelse
    <x-filament::section heading="Historique de la requête">
        @foreach($this->record->events as $event)
            <p>{{ $event->created_at->format('d/m/Y H:i') }} · {{ ['submitted'=>'Envoyée','approved'=>'Approuvée','rejected'=>'Refusée','cancelled'=>'Retirée','reassigned'=>'Réaffectée'][$event->event] ?? $event->event }} @if($event->comment) — {{ $event->comment }} @endif</p>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>

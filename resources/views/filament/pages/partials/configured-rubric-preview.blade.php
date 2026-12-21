{{-- Le suivi est réservé au compositeur ; les valeurs et les titres restent échappés. --}}
@php
    use App\Filament\Support\PrototypeRevisions;
    $content = \App\Modules\ContentConfiguration\Application\NormalizeListInput::clean($content ?? []);
    $definition = $this->rubricDefinition((int) ($rubric_id ?? 0), $_tracking_id ?? null);
    $rubricId = $_tracking_id ?? '';
    $deleted = PrototypeRevisions::deletedId($this, $rubricId);
    $rubricAdded = ! isset($this->revisionReference[$rubricId]);
@endphp
<div style="display: grid; gap: 1.5rem; padding: 1.25rem; line-height: 1.75; overflow-wrap: anywhere;">
    @foreach ($definition['groups'] ?? [] as $group)
        {{-- Un groupe facultatif vide disparaît ; les lignes barrées restent consultables. --}}
        @continue(! $group['required'] && $group['allowed_blocks'][0] !== 'paragraph'
            && ! \App\Modules\ContentConfiguration\Application\ListGroupContent::hasContent($content[$group['key']] ?? [], includeDeleted: true))
        @php
            $blocks = $content[$group['key']] ?? [];
            $firstBlock = reset($blocks);
            $headingId = ($group['optional'] ?? false) ? ($firstBlock['data']['_tracking_id'] ?? null) : $rubricId;
        @endphp
        @continue($headingId === null)
        <div style="display: grid; gap: .625rem; min-width: 0;">
            @if (filled($group['label']))
                <h4 style="font-weight: 600; line-height: 1.5;">{{ PrototypeRevisions::rubricLine($this, ['_tracking_id' => $headingId], $group['label'], parentDeleted: $deleted, rubricAdded: true) }}</h4>
            @endif
            @foreach ($content[$group['key']] ?? [] as $block)
                @php
                    $values = $block['data'] ?? [];
                    $oldBlock = $this->revisionReference[$values['_tracking_id'] ?? ''] ?? [];
                    $blockDeleted = $deleted || PrototypeRevisions::deletedId($this, $values['_tracking_id'] ?? '');
                @endphp
                @if ($block['type'] === 'paragraph')
                    <p style="white-space: pre-line;">{{ PrototypeRevisions::rubricLine($this, $values, $values['text'] ?? '', $oldBlock['text'] ?? null, $blockDeleted, $rubricAdded) }}</p>
                @elseif ($group['item_format'] === 'alarms')
                    <ul style="display: grid; gap: .375rem; list-style: disc; padding-inline-start: 1.5rem;">
                        @foreach ($values['alarms'] ?? [] as $alarm)
                            @php
                                $old = $this->revisionReference[$alarm['_tracking_id'] ?? ''] ?? null;
                            @endphp
                            <li>{{ PrototypeRevisions::rubricLine($this, [...$alarm, '_badge_unit' => $values['unit'] ?? '%'], PrototypeRevisions::alarmText($alarm, $values['unit'] ?? '%'), $old === null ? null : PrototypeRevisions::alarmText($old, $oldBlock['unit'] ?? '%'), $blockDeleted, $rubricAdded) }}</li>
                        @endforeach
                    </ul>
                @elseif ($block['type'] === 'nested_list')
                    @include($nestedListView ?? 'filament.pages.partials.document-nested-list', ['items' => $values['items'] ?? [], 'level' => 1, 'tracking' => true, 'parentDeleted' => $blockDeleted])
                @else
                    @php
                        $numbered = $block['type'] === 'numbered_list';
                        $structured = in_array($group['item_format'], ['parameters', 'timers'], true);
                        $prefix = $group['item_format'] === 'parameters' ? 'P' : 'T';
                        $originalPositions = array_flip(array_column(array_values($oldBlock['items'] ?? []), '_tracking_id'));
                        $activeIndex = 0;
                    @endphp
                    <ul style="display: grid; gap: .375rem; list-style: {{ $numbered ? 'decimal' : 'disc' }}; padding-inline-start: 1.5rem;">
                        @foreach ($values['items'] ?? [] as $item)
                            @php
                                $old = $this->revisionReference[$item['_tracking_id'] ?? ''] ?? null;
                                $itemDeleted = $blockDeleted || isset($this->revisionDeleted[$item['_tracking_id'] ?? '']);
                                if (! $itemDeleted) { $activeIndex++; }
                                $position = ($originalPositions[$item['_tracking_id'] ?? ''] ?? 0) + 1;
                                $text = $structured ? PrototypeRevisions::structuredText($item, $prefix, $itemDeleted ? $position : $activeIndex) : ($item['text'] ?? '');
                                $original = $old === null ? null : ($structured ? PrototypeRevisions::structuredText($old, $prefix, $position) : ($old['text'] ?? ''));
                            @endphp
                            <li>{{ PrototypeRevisions::rubricLine($this, $item, $text, $original, $deleted, $rubricAdded) }}</li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </div>
    @endforeach
</div>

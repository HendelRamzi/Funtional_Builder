@php
    preg_match('/\((AND|OR)\)\s*$/i', $group['label'] ?? '', $operator);
@endphp

@if (! isset($operator[1]))
    @include('filament.pages.partials.document-nested-list')
@else
    <ul class="tb-condition-list" @if ($level > 1) data-nested @endif>
        @foreach ($items as $item)
            @php
                $id = $item['_tracking_id'] ?? '';
                $deleted = $parentDeleted || isset($this->revisionDeleted[$id]);
                $hasChildren = ! empty($item['children']) && $level < 6;
                $original = $this->revisionReference[$id]['text'] ?? null;
            @endphp
            <li @class(['rubric-deleted-branch' => $deleted && ! $parentDeleted && $hasChildren])>
                <div class="tb-condition-row">
                    <span class="tb-operator">{{ strtoupper($operator[1]) }}</span>
                    <span>{{ \App\Filament\Support\PrototypeRevisions::rubricLine($this, $item, $item['text'] ?? '', $original, $parentDeleted, $rubricAdded) }}</span>
                </div>
                @if ($hasChildren)
                    @include('filament.pages.test-builder.condition-list', [
                        'items' => $item['children'], 'level' => $level + 1, 'parentDeleted' => $deleted,
                    ])
                @endif
            </li>
        @endforeach
    </ul>
@endif

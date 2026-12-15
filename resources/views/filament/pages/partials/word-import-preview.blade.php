<div style="display: grid; gap: 1rem;">
    @php
        $labels = [
            'section' => 'Section', 'equipment' => 'Équipement', 'rubric' => 'Rubrique', 'content' => 'Contenu',
            'group' => 'Groupe', 'corrected' => 'Associé', 'learned' => 'Règle appliquée', 'ambiguous' => 'À vérifier',
            'metadata' => 'Information', 'description' => 'Description', 'ignored' => 'Non reconnue',
        ];
    @endphp
    @if (filled($template))
        <p>Modèle Word <strong>{{ $template }}</strong></p>
    @endif
    <div style="display: flex; flex-wrap: wrap; gap: 1rem;">
        <div style="flex: 1 1 22rem; min-width: 0;">
            <x-filament::section heading="Texte Word" compact>
                @if ($targets !== [])
                    <p style="margin-block-end: .5rem;">Sélectionnez un titre ou un bloc signalé pour choisir sa destination.</p>
                @endif
                <ol aria-label="Lignes du document Word" style="max-height: 45vh; overflow: auto; display: grid; gap: .4rem;">
                    @foreach ($lines as $index => $line)
                        @php
                            $kind = $sources[$index] ?? 'ignored';
                        @endphp
                        <li wire:key="word-import-line-{{ $index }}" style="display: flex; gap: .5rem; align-items: baseline; overflow-wrap: anywhere; font-weight: {{ $index === $selectedSource ? 600 : 400 }};">
                            <span aria-label="Ligne {{ $index + 1 }}">{{ $index + 1 }}.</span>
                            <span style="padding-inline-start: {{ min($line['depth'] ?? 0, 5) * .5 }}rem;">
                                @if (isset($targets[$index]))
                                    <button type="button" wire:click="selectWordImportLine({{ $index }})" style="text-align: start; text-decoration: underline;">{{ $line['text'] !== '' ? $line['text'] : 'Titre Word vide' }}</button>
                                @else
                                    {{ $line['text'] !== '' ? $line['text'] : 'Titre Word vide' }}
                                @endif
                                <x-filament::badge size="sm" :color="in_array($kind, ['ambiguous', 'ignored'], true) ? 'warning' : 'gray'">
                                    {{ $labels[$kind] }}
                                </x-filament::badge>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </x-filament::section>
        </div>

        <div style="flex: 1 1 22rem; min-width: 0;">
            <x-filament::section heading="Arbre de l’import" compact>
                <div style="max-height: 45vh; overflow: auto; overflow-wrap: anywhere;">
                    @forelse ($sections as $section)
                        <details open style="margin-block-end: .5rem;">
                            <summary>{{ $sectionLabels[$section['type']] ?? $section['type'] }}</summary>
                            <div style="padding-inline-start: 1rem;">
                                @foreach ($section['data']['equipments'] as $equipment)
                                    <details open>
                                        <summary>{{ $equipment['tag'] }} @if (filled($equipment['description'])) — {{ $equipment['description'] }} @endif</summary>
                                        <div style="padding-inline-start: 1rem;">
                                            @foreach ($equipment['rubrics'] as $rubric)
                                                @php
                                                    $definition = $rubricDefinitions->get($rubric['data']['rubric_id']);
                                                    $groups = array_column($definition?->definition['groups'] ?? [], 'label', 'key');
                                                @endphp
                                                <details open>
                                                    <summary>{{ $definition?->label ?? $rubric['type'] }}</summary>
                                                    <div style="padding-inline-start: 1rem;">
                                                        @foreach ($rubric['data']['content'] as $group => $blocks)
                                                            @if (filled($groups[$group] ?? null))
                                                                <p>{{ $groups[$group] }}</p>
                                                            @endif
                                                            @foreach ($blocks as $block)
                                                                @if (array_key_exists('text', $block['data']))
                                                                    <p style="white-space: pre-line;">{{ $block['data']['text'] }}</p>
                                                                @else
                                                                    @if (filled($block['data']['unit'] ?? null))
                                                                        <p>Unité {{ $block['data']['unit'] }}</p>
                                                                    @endif
                                                                    @include('filament.pages.partials.word-import-tree-items', ['items' => $block['data']['items'] ?? $block['data']['alarms'] ?? []])
                                                                @endif
                                                            @endforeach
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
                        <p>Aucune section reconnue.</p>
                    @endforelse
                </div>
            </x-filament::section>
        </div>
    </div>

    @if ($warnings !== [])
        <x-filament::section heading="Éléments à vérifier" compact>
            <ul style="max-height: 12rem; overflow: auto; padding-inline-start: 1.25rem; list-style: disc;">
                @foreach ($warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    <details>
        <summary>État du formulaire (JSON)</summary>
        <pre tabindex="0" aria-label="JSON du formulaire" style="max-height: 40vh; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere;">{{ $json }}</pre>
    </details>
</div>

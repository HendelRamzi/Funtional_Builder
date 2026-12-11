{{-- Cet aperçu ne valide et n'enregistre jamais le formulaire en cours de composition. --}}
<article data-rubric-preview style="overflow-wrap: anywhere; display: grid; gap: 1.25rem;">
    <h2 style="font-size: 1.15rem; font-weight: 700;">{{ filled($label) ? $label : 'Titre de la rubrique' }}</h2>

    @forelse ($groups as $block)
        @php
            $group = is_array($block['data'] ?? null) ? $block['data'] : [];
            $format = $group['block_type'] ?? $group['allowed_blocks'][0] ?? null;
            // La présentation métier est indépendante du bloc de liste utilisé.
            if ($format === 'bullet_list' && ($group['item_format'] ?? 'text') !== 'text') {
                $format = $group['item_format'];
            }
            $depth = max(1, min(6, (int) ($group['max_depth'] ?? 2)));
        @endphp
        <div style="display: grid; gap: .65rem;">
            @if (filled($group['label'] ?? null))
                <h3 style="font-weight: 700;">{{ $group['label'] }}</h3>
            @endif

            @switch($format)
                @case('paragraph')
                    <p>Exemple de texte décrivant le fonctionnement de l’équipement.</p>
                    @break
                @case('bullet_list')
                    <ul style="list-style-type: disc; padding-inline-start: 1.5rem;">
                        <li>Premier élément</li><li>Deuxième élément</li>
                    </ul>
                    @break
                @case('numbered_list')
                    <ol style="list-style-type: decimal; padding-inline-start: 1.5rem;">
                        <li>Premier élément</li><li>Deuxième élément</li>
                    </ol>
                    @break
                @case('nested_list')
                    @include('content-configuration::rubric-preview-nested-list', ['level' => 1, 'depth' => $depth])
                    @break
                @case('alarms')
                    <ul style="list-style-type: disc; padding-inline-start: 1.5rem;">
                        <li>AH – 5 bar{{ app(\App\Modules\ContentConfiguration\Application\AlarmDelayText::class)->suffix(20) }}</li>
                        <li>AL – 2 bar</li>
                    </ul>
                    @break
                @case('parameters')
                    <ul style="list-style-type: disc; padding-inline-start: 1.5rem;">
                        <li>P01 - 50 % - Apertura de referencia</li>
                        <li>P02 - 80 % - Apertura máxima</li>
                    </ul>
                    @break
                @case('timers')
                    <ul style="list-style-type: disc; padding-inline-start: 1.5rem;">
                        <li>T01 - 5 s - Tiempo de apertura</li>
                        <li>T02 - 10 s - Tiempo de cierre</li>
                    </ul>
                    @break
                @default
                    <p class="text-sm text-gray-500 dark:text-gray-400">Choisissez un format pour afficher son aperçu.</p>
            @endswitch
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Ajoutez un groupe pour prévisualiser son contenu.</p>
    @endforelse
</article>

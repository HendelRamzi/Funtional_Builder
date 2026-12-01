{{-- La profondeur de l'exemple suit la configuration, dans la limite technique autorisée. --}}
<ul style="list-style-type: {{ $level === 1 ? 'disc' : 'circle' }}; padding-inline-start: 1.5rem;">
    <li>
        <span>{{ $level === 1 ? 'Première condition' : 'Condition de niveau '.$level }}</span>
        @if ($level < $depth)
            @include('content-configuration::rubric-preview-nested-list', ['level' => $level + 1, 'depth' => $depth])
        @endif
    </li>
    @if ($level === 1)
        <li><span>Deuxième condition</span></li>
    @endif
</ul>

@if ($errors !== [])
    <ul role="alert" style="color: var(--danger-600); padding-inline-start: 1.25rem; list-style: disc;">
        @foreach ($errors as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

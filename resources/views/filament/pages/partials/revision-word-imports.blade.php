<ul class="space-y-3">
    @foreach ($imports as $import)
        <li>
            <strong>{{ $import->details['word_import'] }}</strong>
            <div class="text-sm text-gray-500 dark:text-gray-400">
                {{ $import->author?->name ?? 'Auteur inconnu' }}
                @if ($import->created_at)
                    · <time datetime="{{ $import->created_at->toIso8601String() }}">{{ $import->created_at->format(__('d/m/Y à H:i T')) }}</time>
                @endif
            </div>
        </li>
    @endforeach
</ul>

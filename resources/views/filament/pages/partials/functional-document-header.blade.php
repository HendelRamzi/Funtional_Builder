<header class="functional-document-header">
    <style>
        .functional-document-header {
            display: grid;
            gap: 1rem;
            padding-block-end: 1.25rem;
            border-block-end: 1px solid var(--gray-200);
        }

        .functional-document-header-main {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: .75rem 1.25rem;
        }

        .functional-document-header .fi-header-heading { overflow-wrap: anywhere; }
        .functional-document-header-status {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .5rem .75rem;
            margin-block-start: .5rem;
            color: var(--gray-600);
            font-size: .875rem;
        }

        .dark .functional-document-header { border-color: var(--gray-800); }
        .dark .functional-document-header-status { color: var(--gray-400); }
    </style>

    @if ($breadcrumbs)
        <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
    @endif

    <div class="functional-document-header-main">
        <div>
            <h1 class="fi-header-heading">{{ $title }}</h1>

            <div class="functional-document-header-status">
                <span>{{ __('Révision :label', ['label' => $revisionLabel]) }}</span>
                <x-filament::badge color="gray" :icon="$canEdit ? null : 'heroicon-o-lock-closed'">
                    {{ $canEdit ? __('Brouillon') : __('Lecture seule') }}
                </x-filament::badge>
                <span>{{ $canEdit ? __('Enregistrement manuel') : __('Commentaires accessibles') }}</span>
                @if (filled($previousProjectCode))
                    <x-filament::badge color="warning">
                        {{ __('Ancien code projet :code', ['code' => $previousProjectCode]) }}
                    </x-filament::badge>
                @endif
            </div>
        </div>

        <x-filament::actions :actions="$actions" />
    </div>
</header>

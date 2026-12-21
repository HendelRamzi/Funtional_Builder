@php
    use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
    use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
    use Illuminate\Support\Number;

    $revisionUrl = fn ($revision) => FunctionalDocumentResource::getUrl('compose', [
        'record' => $revision->functional_document_id, 'revision' => $revision->id,
    ]);
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.dashboard-styles')

    <div class="workspace-dashboard">
        <div class="workspace-dashboard-metrics">
            @foreach ([
                [__('Brouillons à reprendre'), $draftCount, $draftsUrl, 'heroicon-o-document-text'],
                [__('Demandes à traiter'), $requestCount, $requestsUrl, 'heroicon-o-inbox'],
                [__('Discussions ouvertes'), $openDiscussions, $discussionsUrl, 'heroicon-o-chat-bubble-left'],
            ] as [$label, $count, $url, $icon])
                @php($tag = $url ? 'a' : 'div')
                <{{ $tag }} @if ($url) href="{{ $url }}" @endif class="workspace-dashboard-card workspace-dashboard-metric">
                    <x-filament::icon :icon="$icon" class="workspace-dashboard-metric-icon" />
                    <span><span>{{ $label }}</span><strong>{{ Number::format($count) }}</strong></span>
                    @if ($url)
                        <x-filament::icon icon="heroicon-o-arrow-right" class="workspace-dashboard-arrow" />
                    @endif
                </{{ $tag }}>
            @endforeach
        </div>

        <div class="workspace-dashboard-columns">
            <section class="workspace-dashboard-card workspace-dashboard-section" aria-labelledby="dashboard-drafts">
                <div class="workspace-dashboard-section-header">
                    <h2 id="dashboard-drafts">{{ __('Reprendre un brouillon') }}</h2>
                    @if ($draftsUrl)
                        <x-filament::link :href="$draftsUrl" icon="heroicon-o-arrow-right" icon-position="after">{{ __('Tous les brouillons') }}</x-filament::link>
                    @endif
                </div>
                @if ($drafts->isNotEmpty())
                    <table class="workspace-dashboard-table workspace-dashboard-drafts">
                        <thead><tr>
                            <th scope="col">{{ __('Fonctionnel') }}</th>
                            <th scope="col">{{ __('Révision') }}</th>
                            <th scope="col">{{ __('Dernière modification') }}</th>
                            <th scope="col"><span class="fi-sr-only">{{ __('Ouvrir') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($drafts as $draft)
                                <tr>
                                    <th scope="row">
                                        <a class="workspace-dashboard-record" href="{{ $revisionUrl($draft) }}">
                                            <x-filament::icon icon="heroicon-o-document-text" />
                                            <span>
                                                <strong>{{ $draft->document->title }}</strong>
                                                <small>{{ $draft->document->project->name }}</small>
                                                <small class="workspace-dashboard-mobile-date"><time datetime="{{ $draft->updated_at?->toAtomString() }}">{{ $draft->updated_at?->isoFormat('LL') }}</time></small>
                                            </span>
                                        </a>
                                    </th>
                                    <td>{{ __('Rév. ') }}{{ $draft->label }}</td>
                                    <td><time datetime="{{ $draft->updated_at?->toAtomString() }}">{{ $draft->updated_at?->isoFormat('LL') }}</time></td>
                                    <td><x-filament::icon-button tag="a" :href="$revisionUrl($draft)" icon="heroicon-o-arrow-right" color="gray" :label="__('Ouvrir').' · '.$draft->document->title" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="workspace-dashboard-empty">{{ __('Aucun brouillon à reprendre.') }}</p>
                @endif
            </section>

            <section class="workspace-dashboard-card workspace-dashboard-section" aria-labelledby="dashboard-requests">
                <div class="workspace-dashboard-section-header">
                    <h2 id="dashboard-requests">{{ __('Demandes à traiter') }}</h2>
                    @if ($requestsUrl)
                        <x-filament::link :href="$requestsUrl" icon="heroicon-o-arrow-right" icon-position="after">{{ __('Voir les requêtes') }}</x-filament::link>
                    @endif
                </div>
                <ul class="workspace-dashboard-requests">
                    @forelse ($requests as $request)
                        <li>
                            @php($requestTitle = $request->payload['subject_label'] ?? __('Requête'))
                            @php($requestUrl = WorkflowRequestResource::getUrl('view', ['record' => $request]))
                            <a class="workspace-dashboard-record" href="{{ $requestUrl }}">
                                <x-filament::icon icon="heroicon-o-document-text" />
                                <span><strong>{{ $requestTitle }}</strong><small>{{ __($request->payload['type_label'] ?? $request->type) }}</small></span>
                            </a>
                            <x-filament::badge color="warning">{{ __('À examiner') }}</x-filament::badge>
                            <x-filament::icon-button tag="a" :href="$requestUrl" icon="heroicon-o-arrow-right" color="gray" :label="__('Examiner').' · '.$requestTitle" />
                        </li>
                    @empty
                        <li class="workspace-dashboard-empty">{{ __('Aucune demande à traiter.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="workspace-dashboard-card workspace-dashboard-section" aria-labelledby="dashboard-publications">
            <div class="workspace-dashboard-section-header">
                <h2 id="dashboard-publications">{{ __('Dernières publications') }}</h2>
            </div>
            <ul class="workspace-dashboard-publications">
                @forelse ($publications as $publication)
                    @php($title = $publication->metadata_snapshot['title'] ?? $publication->document->title)
                    <li>
                        <a class="workspace-dashboard-record" href="{{ $revisionUrl($publication) }}">
                            <x-filament::icon icon="heroicon-o-document-text" />
                            <strong>{{ $title }}</strong>
                        </a>
                        <span>{{ __('Révision') }} {{ $publication->label }}</span>
                        <time datetime="{{ $publication->published_at?->toAtomString() }}">{{ $publication->published_at?->isoFormat('LL') }}</time>
                        <span class="workspace-dashboard-published"><x-filament::icon icon="heroicon-o-check-circle" />{{ __('Publiée') }}</span>
                        @if ($publication->document->project->current_word_template_exists)
                            <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-arrow-down-tray"
                                wire:click="mountAction('downloadPublication', { revision: {{ $publication->id }} })">
                                {{ __('Télécharger le Word') }}
                            </x-filament::button>
                        @endif
                    </li>
                @empty
                    <li class="workspace-dashboard-empty">{{ __('Aucune révision publiée.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-filament-panels::page>

<div>
    <p class="rubric-history-context">{{ $title }}</p>
    @livewire(\App\Modules\FunctionalDocuments\Presentation\Filament\RubricHistory::class, ['revisionId' => $revisionId, 'rubricId' => $rubricId], key($revisionId.'-'.$rubricId))
</div>

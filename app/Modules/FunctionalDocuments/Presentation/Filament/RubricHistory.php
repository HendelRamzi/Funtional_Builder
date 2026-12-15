<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament;

use App\Modules\FunctionalDocuments\Application\ReadRubricHistory;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class RubricHistory extends Component
{
    use WithoutUrlPagination;
    use WithPagination;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public string $rubricId;

    public function render(): View
    {
        $revision = DocumentRevision::findOrFail($this->revisionId);
        Gate::authorize('view', $revision);
        $rubric = DocumentElement::where('functional_document_id', $revision->functional_document_id)
            ->where('kind', 'rubric')->findOrFail($this->rubricId);

        return view('filament.pages.partials.rubric-history', [
            'events' => app(ReadRubricHistory::class)->handle($revision, $rubric),
        ]);
    }
}

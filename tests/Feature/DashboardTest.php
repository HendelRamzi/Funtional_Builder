<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_lists_only_accessible_revisions_and_rejects_an_unassigned_download(): void
    {
        $engineer = User::factory()->engineer()->create();
        $document = FunctionalDocument::factory()->create(['title' => 'Pompes visibles']);
        $document->engineers()->attach($engineer, ['assigned_by' => $engineer->id]);
        $draft = DocumentRevision::factory()->for($document, 'document')->create();
        DocumentRevision::factory()->for($document, 'document')->create([
            'status' => 'published', 'sequence_number' => 1, 'published_at' => now(),
            'metadata_snapshot' => ['title' => 'Pompes publiées'],
        ]);
        $hidden = DocumentRevision::factory()->create([
            'status' => 'published', 'published_at' => now(), 'metadata_snapshot' => ['title' => 'Pompes confidentielles'],
        ]);
        DocumentCommentThread::factory()->for($draft, 'revision')->create();
        DocumentCommentThread::factory()->for($draft, 'revision')->create(['resolved_at' => now()]);
        DocumentCommentThread::factory()->for($hidden, 'revision')->create();

        $this->actingAs($engineer)->get(Dashboard::getUrl(panel: 'admin'))->assertOk()
            ->assertSee('Pompes visibles')->assertSee('Pompes publiées')->assertDontSee('Pompes confidentielles')
            ->assertSee('Discussions ouvertes')
            ->assertDontSee('Importer un Word');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $dashboard = Livewire::test(Dashboard::class);
        $this->assertSame(1, $dashboard->viewData('openDiscussions'));
        $dashboard->call('mountAction', 'downloadPublication', ['revision' => $hidden->id])->assertNotFound();
    }

    public function test_dashboard_leads_to_word_import_and_shows_requests_for_the_current_project_manager(): void
    {
        $manager = User::factory()->projectManager()->create();
        $otherManager = User::factory()->projectManager()->create();
        foreach ([
            [$manager, $otherManager, 'Publication à examiner'],
            [$otherManager, $manager, 'Publication d’un autre projet'],
        ] as [$projectManager, $assignee, $title]) {
            $project = Project::factory()->create(['project_manager_id' => $projectManager->id, 'lifecycle' => 'production']);
            $revision = DocumentRevision::factory()->for(FunctionalDocument::factory()->for($project), 'document')->create(['status' => 'submitted']);
            WorkflowRequest::factory()->create([
                'subject_id' => $revision->id, 'assignee_id' => $assignee->id, 'payload' => ['subject_label' => $title],
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($manager);
        Livewire::test(Dashboard::class)->assertSee('Publication à examiner')->assertDontSee('Publication d’un autre projet')
            ->assertActionHasUrl('importWord', FunctionalDocumentResource::getUrl('index', ['action' => 'importWord']));
        Livewire::withQueryParams(['action' => 'importWord'])->test(ListFunctionalDocuments::class)
            ->call('mountDefaultActions')->assertSet('mountedActions.0.name', 'importWord');
    }
}

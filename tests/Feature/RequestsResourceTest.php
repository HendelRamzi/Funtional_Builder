<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\RevisionReview;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\Projects\Application\StartProduction;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\Pages\ListWorkflowRequests;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\Pages\ViewWorkflowRequest;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Parcours public des demandes de publication dans Filament. */
class RequestsResourceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function requestExample(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $document = app(CreateFunctionalDocument::class)->handle($user, Project::factory()->create()->id, 'Fonctionnel production');
        app(StartProduction::class)->handle($document->project, $user);
        $revision = app(RevisionWorkflow::class)->start($document, $user);
        $request = app(RevisionWorkflow::class)->submit($revision, $user, 'Prêt pour validation');

        return [$user, $document, $revision, $request];
    }

    public function test_requests_are_visible_and_approval_publishes_the_submitted_revision(): void
    {
        [$user,$document,$revision,$request] = $this->requestExample();
        Livewire::test(ListWorkflowRequests::class)->assertSuccessful()->assertCanSeeTableRecords([$request]);
        Livewire::test(ViewWorkflowRequest::class, ['record' => $request->id])->assertSuccessful()->assertSee('Prêt pour validation')->callAction('approve')->assertHasNoErrors();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('published', $revision->fresh()->status);
        $this->assertSame($revision->id, $document->fresh()->current_published_revision_id);
    }

    public function test_submitted_composer_is_read_only_and_rejection_reenables_it(): void
    {
        [$user,$document,$revision,$request] = $this->requestExample();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSet('canEdit', false)->call('saveDocument')->assertForbidden();
        Livewire::test(ViewWorkflowRequest::class, ['record' => $request->id])->callAction('reject', ['message' => 'Compléter le contenu'])->assertHasNoErrors();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSet('canEdit', true);
    }

    public function test_review_formats_an_entire_alarm_line_and_excludes_unchanged_lines(): void
    {
        $row = ['id' => 'alarm-1', 'code' => 'AH', 'value' => 5, 'delay' => null];
        $block = ['type' => 'bullet_list', 'data' => ['id' => 'block', 'unit' => 'bar', 'alarms' => [$row, ['id' => 'alarm-2', 'code' => 'AL', 'value' => 2, 'delay' => null]]]];
        $rubric = ['id' => 'rubric', 'definition' => ['label' => 'Alarmas', 'groups' => [['key' => 'alarms', 'label' => null, 'item_format' => 'alarms']]], 'content' => ['alarms' => [$block]]];
        $reference = ['sections' => [['id' => 'section', 'family' => 'valve', 'label' => 'Valves', 'equipments' => [['id' => 'equipment', 'type' => [], 'tag' => 'XV-101', 'description' => 'Vanne', 'rubrics' => [$rubric]]]]]];
        $current = $reference;
        $current['sections'][0]['equipments'][0]['rubrics'][0]['content']['alarms'][0]['data']['alarms'][0]['delay'] = 20;
        $changes = app(RevisionReview::class)->compare($current, $reference);
        $this->assertCount(1, $changes);
        $this->assertSame('AH – 5 bar', $changes[0]['before']);
        $this->assertSame('AH – 5 bar, activada despues de 20 s.', $changes[0]['after']);
    }

    public function test_request_routes_require_authentication(): void
    {
        $this->get(WorkflowRequestResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_repeated_approval_is_rejected_without_duplicate_events(): void
    {
        [$user,$document,$revision,$request] = $this->requestExample();
        app(RequestWorkflow::class)->decide($request, $user, 'approved');
        try {
            app(RequestWorkflow::class)->decide($request, $user, 'approved');
            $this->fail('Une decision ne peut etre rejouee.');
        } catch (ValidationException) {
        }
        $this->assertDatabaseCount('request_events', 2);
    }

    public function test_request_list_accepts_subjects_without_document_relationships(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $project = Project::factory()->create();
        Relation::morphMap(['project' => Project::class]);
        $request = WorkflowRequest::factory()->create(['type' => 'project.example', 'subject_type' => 'project', 'subject_id' => (string) $project->id, 'payload' => ['type_label' => 'Exemple projet', 'subject_label' => 'Objet générique']]);
        Livewire::test(ListWorkflowRequests::class)->assertSuccessful()->assertCanSeeTableRecords([$request])->assertSee('Objet générique');
    }
}

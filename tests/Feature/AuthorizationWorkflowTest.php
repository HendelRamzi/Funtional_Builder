<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\FunctionalDocuments\Application\AssignDocumentEngineers;
use App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\DocumentComments;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use App\Modules\Projects\Application\StartProduction;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Controle les services metier sans dependre de boutons masques. */
class AuthorizationWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function documentExample(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->projectManager()->create();
        $engineer = User::factory()->engineer()->create();
        $project = Project::factory()->create(['project_manager_id' => $manager->id]);
        $document = app(CreateFunctionalDocument::class)->handle($manager, $project->id, 'Fonctionnel affecté');
        app(AssignDocumentEngineers::class)->handle($document, $manager, [$engineer->id]);

        return [$manager, $engineer, $project, $document];
    }

    public function test_functional_document_row_opens_the_composer_and_groups_its_actions(): void
    {
        [$manager, , , $document] = $this->documentExample();
        $this->actingAs($manager);
        $composeUrl = FunctionalDocumentResource::getUrl('compose', ['record' => $document]);

        $page = Livewire::test(ListFunctionalDocuments::class)
            ->assertCanSeeTableRecords([$document])
            ->assertTableActionHasUrl('compose', $composeUrl, $document)
            ->assertTableActionVisible('edit', $document)
            ->assertTableActionVisible('assignEngineers', $document);

        $table = $page->instance()->getTable();
        $this->assertSame($composeUrl, $table->getRecordUrl($document));
        $this->assertCount(1, $table->getRecordActions());
        $menu = $table->getRecordActions()[0];
        $this->assertInstanceOf(ActionGroup::class, $menu);
        $this->assertTrue($menu->isIconButton());
        $this->assertSame(Heroicon::EllipsisVertical, $menu->getIcon());
    }

    public function test_an_assigned_engineer_publishes_in_development_but_only_its_manager_approves_in_production(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($document->draft, $engineer, 0, ['sections' => []], []);
        app(RevisionWorkflow::class)->publish($revision, $engineer, publicationComment: 'Révision validée.');
        app(StartProduction::class)->handle($project, $manager);
        $revision = app(RevisionWorkflow::class)->start($document, $engineer);
        $this->actingAs($engineer);
        $composer = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id]);
        $composer->callAction('submitPublication', data: ['publication_comment' => ''])
            ->assertHasFormErrors(['publication_comment' => 'required']);
        $this->assertSame('draft', $revision->fresh()->status);

        $composer->fillForm(['publication_comment' => 'Vérification des sécurités terminée.'])
            ->callMountedAction()->assertHasNoErrors();
        $request = WorkflowRequest::where('subject_id', $revision->id)->firstOrFail();
        $this->assertSame('Vérification des sécurités terminée.', $request->message);
        $this->assertNull($revision->fresh()->publication_comment);
        $this->assertSame($manager->id, $request->assignee_id);
        foreach ([$engineer, User::factory()->projectManager()->create()] as $unauthorized) {
            try {
                app(RequestWorkflow::class)->decide($request, $unauthorized, 'approved');
                $this->fail('Seul le chef de ce projet peut approuver.');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame('pending', $request->fresh()->status);
        app(RequestWorkflow::class)->decide($request, $manager, 'approved');
        $this->assertSame('published', $revision->fresh()->status);
        $this->assertSame('1', $document->fresh()->currentPublishedRevision->label);
        $this->assertSame('Vérification des sécurités terminée.', $revision->fresh()->publication_comment);
    }

    public function test_engineers_cannot_bypass_production_permissions_using_internal_publication_flags(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        app(StartProduction::class)->handle($project, $manager);
        $revision = app(RevisionWorkflow::class)->start($document, $engineer);
        foreach ([[false, false], [true, false], [false, true]] as [$fromRequest,$transition]) {
            try {
                app(RevisionWorkflow::class)->publish($revision, $engineer, $fromRequest, $transition);
                $this->fail('Drapeau interne sans autorisation.');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame('draft', $revision->fresh()->status);
    }

    public function test_removed_assignment_denies_a_live_composer_save(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        $this->actingAs($engineer);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSet('canEdit', true);
        app(AssignDocumentEngineers::class)->handle($document, $manager, []);
        $page->call('saveDocument')->assertNotFound();
        $this->assertSame(0, $document->draft->save_version);
    }

    public function test_engineer_cannot_create_a_functional_or_assign_other_engineers(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        try {
            app(CreateFunctionalDocument::class)->handle($engineer, $project->id, 'Interdit');
            $this->fail('Creation interdite.');
        } catch (AuthorizationException) {
        }
        $this->assertDatabaseCount('functional_documents', 1);
        $this->expectException(AuthorizationException::class);
        app(AssignDocumentEngineers::class)->handle($document, $engineer, []);
    }

    public function test_only_active_engineers_can_be_assigned(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        $this->expectException(ValidationException::class);
        app(AssignDocumentEngineers::class)->handle($document, $manager, [$manager->id]);
    }

    public function test_an_unassigned_user_cannot_create_comments(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        $outsider = User::factory()->engineer()->create();
        $this->expectException(AuthorizationException::class);
        app(DocumentComments::class)->post($document->draft, $outsider, null, null, 'Interdit');
    }

    public function test_only_request_author_can_withdraw_and_withdrawal_restores_editing(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        app(StartProduction::class)->handle($project, $manager);
        $revision = app(RevisionWorkflow::class)->start($document, $engineer);
        $request = app(RevisionWorkflow::class)->submit($revision, $engineer, 'Révision prête à publier.');
        try {
            app(RequestWorkflow::class)->decide($request, $manager, 'cancelled');
            $this->fail('Retrait reserve a l auteur.');
        } catch (AuthorizationException) {
        }
        app(RequestWorkflow::class)->decide($request, $engineer, 'cancelled');
        $this->assertSame('draft', $revision->fresh()->status);
        $this->assertSame('cancelled', $request->fresh()->status);
    }

    public function test_removing_an_assignment_also_hides_the_authors_pending_document_requests(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        app(StartProduction::class)->handle($project, $manager);
        $revision = app(RevisionWorkflow::class)->start($document, $engineer);
        $request = app(RevisionWorkflow::class)->submit($revision, $engineer, 'Révision prête à publier.');
        app(AssignDocumentEngineers::class)->handle($document, $manager, []);
        $this->assertFalse($engineer->can('view', $request));
        $this->assertSame(0, app(AccessScope::class)->requests(WorkflowRequest::query(), $engineer)->count());
    }

    public function test_a_former_manager_does_not_keep_project_access_after_role_downgrade(): void
    {
        [$manager,$engineer,$project,$document] = $this->documentExample();
        $manager->syncRoles(ApplicationRole::Engineer->value);
        $this->assertFalse($manager->can('view', $project));
        $this->assertFalse($manager->can('view', $document));
    }
}

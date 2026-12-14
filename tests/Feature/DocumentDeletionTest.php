<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\DeleteDocument;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentMessage;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentExport;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\RubricDefinitionVersion;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\EditFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Infrastructure\Eloquent\RequestEvent;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use App\Modules\Requests\Presentation\Filament\Resources\WorkflowRequests\WorkflowRequestResource;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Suppressions physiques et préservation des contenus partagés. */
class DocumentDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function example(): array
    {
        $actor = User::factory()->superAdmin()->create();
        $this->actingAs($actor);
        $document = app(CreateFunctionalDocument::class)->handle($actor, Project::factory()->create()->id, 'Fonctionnel');
        $id = (string) Str::uuid();
        $state = ['sections' => [$id => ['type' => 'valve', 'data' => ['_tracking_id' => $id, 'equipments' => []]]]];
        $revision = app(SaveRevision::class)->handle($document->draft, $actor, 0, $state, []);

        return [$actor, $document, $revision];
    }

    public function test_deleting_a_functional_removes_its_whole_graph_but_keeps_other_documents_and_the_project(): void
    {
        [$actor, $document, $revision] = $this->example();
        app(RevisionWorkflow::class)->publish($revision, $actor, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($document, $actor);
        $other = FunctionalDocument::factory()->create(['project_id' => $document->project_id]);
        $document->engineers()->attach($actor, ['assigned_by' => $actor->id]);
        $thread = DocumentCommentThread::factory()->create(['revision_id' => $next->id, 'element_id' => $revision->entries()->first()->element_id]);
        $message = DocumentCommentMessage::factory()->create(['thread_id' => $thread->id]);
        $message->delete();
        $thread->delete();
        $request = WorkflowRequest::factory()->create(['subject_id' => $next->id]);
        RequestEvent::factory()->create(['request_id' => $request->id]);
        $definition = RubricDefinitionVersion::factory()->create();
        DocumentElementVersion::factory()->create(['element_id' => $thread->element_id, 'definition_version_id' => $definition->id]);

        app(DeleteDocument::class)->handle($document, $actor);

        foreach (['document_revisions', 'document_elements', 'document_element_versions', 'revision_elements', 'document_changes', 'document_comment_threads', 'document_comment_messages', 'functional_document_user', 'requests', 'request_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertModelMissing($document);
        $this->assertModelMissing($definition);
        $this->assertModelExists($other);
        $this->assertDatabaseHas('projects', ['id' => $document->project_id]);
    }

    public function test_deleting_a_published_base_keeps_its_successors_reference_and_shared_versions(): void
    {
        [$actor, $document, $revision] = $this->example();
        app(RevisionWorkflow::class)->publish($revision, $actor, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($document, $actor);
        $store = app(RevisionStore::class);
        $before = $store->reference($next);
        $current = $store->read($next)->toArray();
        $version = $next->entries()->first()->element_version_id;

        app(DeleteDocument::class)->handle($revision, $actor);

        $this->assertModelMissing($revision);
        $this->assertNull($next->fresh()->base_revision_id);
        $this->assertSame($before, $store->clean($store->reference($next->fresh())));
        $this->assertSame($current, $store->read($next->fresh())->toArray());
        $this->assertDatabaseHas('document_element_versions', ['id' => $version]);
        $this->assertNull($document->fresh()->current_published_revision_id);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSet('showRevisionChanges', true);
    }

    public function test_deleting_the_current_publication_selects_the_previous_one_and_deleting_the_last_leaves_none(): void
    {
        [$actor, $document, $revision] = $this->example();
        app(RevisionWorkflow::class)->publish($revision, $actor, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($document, $actor);
        app(RevisionWorkflow::class)->publish($next, $actor, publicationComment: 'Révision validée.');

        app(DeleteDocument::class)->handle($next, $actor);
        $this->assertSame($revision->id, $document->fresh()->current_published_revision_id);
        app(DeleteDocument::class)->handle($revision, $actor);
        $this->assertNull($document->fresh()->current_published_revision_id);
        $this->assertDatabaseCount('document_element_versions', 0);
        $this->assertModelExists($document);
    }

    public function test_a_version_only_used_by_an_initial_reference_is_kept(): void
    {
        [$actor, $document, $revision] = $this->example();
        app(RevisionWorkflow::class)->publish($revision, $actor, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($document, $actor);
        $reference = app(RevisionStore::class)->reference($next);
        DB::table('revision_elements')->where('revision_id', $next->id)->delete();

        app(DeleteDocument::class)->handle($revision, $actor);

        $this->assertSame($reference, app(RevisionStore::class)->clean(app(RevisionStore::class)->reference($next->fresh())));
        $this->assertDatabaseCount('document_element_versions', 1);
    }

    public function test_deletion_requires_the_permission_and_the_document_scope(): void
    {
        [$admin, $document, $revision] = $this->example();
        $engineer = User::factory()->engineer()->create();
        $document->engineers()->attach($engineer, ['assigned_by' => $admin->id]);
        $this->assertFalse(Gate::forUser($engineer)->allows('delete', $document));
        $this->assertFalse(Gate::forUser($engineer)->allows('delete', $revision));
        $engineer->givePermissionTo(['documents.delete', 'revisions.delete']);
        $this->assertTrue(Gate::forUser($engineer)->allows('delete', $document));
        $this->assertTrue(Gate::forUser($engineer)->allows('delete', $revision));
        $document->engineers()->detach();
        $this->assertFalse(Gate::forUser($engineer)->allows('delete', $document));
        try {
            app(DeleteDocument::class)->handle($document, $engineer);
            $this->fail('Une affectation retirée interdit la suppression.');
        } catch (AuthorizationException) {
            $this->assertModelExists($document);
        }
        $this->expectException(AuthorizationException::class);
        app(DeleteDocument::class)->handle($revision, $engineer);
    }

    public function test_a_failed_deletion_rolls_back_the_whole_graph(): void
    {
        [$actor, $document, $revision] = $this->example();
        Storage::fake('local');
        Storage::disk('local')->put('exports/test.docx', 'document');
        DocumentExport::factory()->create(['revision_id' => $revision->id]);
        $event = 'eloquent.deleting: '.FunctionalDocument::class;
        Event::listen($event, fn () => throw new \RuntimeException('Échec simulé.'));
        try {
            app(DeleteDocument::class)->handle($document, $actor);
            $this->fail('La suppression doit échouer.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Échec simulé.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertModelExists($document);
        $this->assertModelExists($revision);
        $this->assertDatabaseCount('document_elements', 1);
        $this->assertDatabaseCount('document_element_versions', 1);
        $this->assertDatabaseCount('revision_elements', 1);
        $this->assertDatabaseCount('document_exports', 1);
        Storage::disk('local')->assertExists('exports/test.docx');
    }

    public function test_filament_table_actions_delete_the_selected_document_and_revision(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$actor, $document, $revision] = $this->example();
        Livewire::test(ListDocumentRevisions::class)
            ->callAction(TestAction::make('delete')->table($revision))
            ->assertNotified();
        $this->assertModelMissing($revision);
        $this->assertModelExists($document);
        Livewire::test(ListFunctionalDocuments::class)
            ->callAction(TestAction::make('delete')->table($document))
            ->assertNotified();
        $this->assertModelMissing($document);
    }

    public function test_a_functional_without_revisions_opens_its_metadata_and_can_restart_with_an_empty_revision(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$actor, $document, $revision] = $this->example();
        app(DeleteDocument::class)->handle($revision, $actor);
        $url = FunctionalDocumentResource::getUrl('edit', ['record' => $document]);
        Livewire::test(ListFunctionalDocuments::class)->assertTableActionHasUrl('compose', $url, $document);
        Livewire::test(EditFunctionalDocument::class, ['record' => $document->id])
            ->callAction('startRevision')->assertRedirect();
        $new = $document->draft()->firstOrFail();
        $this->assertSame('A', $new->label);
        $this->assertSame([], app(RevisionStore::class)->read($new)->sections);
    }

    public function test_deletion_actions_are_hidden_without_permission(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$actor, $document, $revision] = $this->example();
        $engineer = User::factory()->engineer()->create();
        $document->engineers()->attach($engineer, ['assigned_by' => $actor->id]);
        $this->actingAs($engineer);
        Livewire::test(ListFunctionalDocuments::class)->assertTableActionHidden('delete', $document);
        Livewire::test(ListDocumentRevisions::class)->assertTableActionHidden('delete', $revision);
    }

    public function test_deleting_a_submitted_revision_removes_its_request_events_and_notification(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$actor, $document, $revision] = $this->example();
        $revision->update(['status' => 'submitted']);
        $request = WorkflowRequest::factory()->create(['subject_id' => $revision->id]);
        RequestEvent::factory()->create(['request_id' => $request->id]);
        Notification::make()->title('Publication')->actions([
            Action::make('review')->url(WorkflowRequestResource::getUrl('view', ['record' => $request])),
        ])->sendToDatabase($actor);
        Notification::make()->title('Autre notification')->sendToDatabase($actor);

        app(DeleteDocument::class)->handle($revision, $actor);

        $this->assertModelMissing($request);
        $this->assertDatabaseCount('request_events', 0);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('Autre notification', $actor->notifications()->first()->data['title']);
    }

    public function test_deleting_a_functional_keeps_definitions_used_by_another_document(): void
    {
        [$actor, $document, $revision] = $this->example();
        $definition = RubricDefinitionVersion::factory()->create();
        DocumentElementVersion::factory()->create(['element_id' => $revision->entries()->first()->element_id, 'definition_version_id' => $definition->id]);
        $otherVersion = DocumentElementVersion::factory()->create(['payload' => ['type' => ['rubrics' => [['definition_version_id' => $definition->id]]]]]);

        app(DeleteDocument::class)->handle($document, $actor);

        $this->assertModelExists($definition);
        $this->assertModelExists($otherVersion);
    }

    public function test_export_files_are_removed_after_the_transaction_commits(): void
    {
        [$actor, $document, $revision] = $this->example();
        Storage::fake('local');
        Storage::disk('local')->put('exports/test.docx', 'document');
        DocumentExport::factory()->create(['revision_id' => $revision->id]);
        app(DeleteDocument::class)->handle($revision, $actor);

        $this->assertDatabaseCount('document_exports', 0);
        Storage::disk('local')->assertMissing('exports/test.docx');
    }
}

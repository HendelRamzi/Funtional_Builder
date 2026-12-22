<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Application\StartProduction;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Contrats de revision, partage des versions et mise en production. */
class RevisionWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function example(): array
    {
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $document = app(CreateFunctionalDocument::class)->handle($user, Project::factory()->create()->id, 'Fonctionnel');
        $revision = $document->draft;
        $id = (string) Str::uuid();
        $state = ['sections' => [$id => ['type' => 'valve', 'data' => ['_tracking_id' => $id, 'equipments' => []]]]];

        return [$user, $document, $revision, $state];
    }

    public function test_database_allows_published_history_but_only_one_open_revision_per_document(): void
    {
        $revision = DocumentRevision::factory()->create(['status' => 'published']);
        $document = ['functional_document_id' => $revision->functional_document_id];
        DocumentRevision::factory()->create([...$document, 'sequence_number' => 1, 'status' => 'published']);
        DocumentRevision::factory()->create([...$document, 'sequence_number' => 2, 'status' => 'submitted']);

        $this->expectException(UniqueConstraintViolationException::class);

        DocumentRevision::factory()->create([...$document, 'sequence_number' => 3, 'status' => 'draft']);
    }

    public function test_database_allows_closed_requests_but_only_one_pending_request_per_subject(): void
    {
        $closed = WorkflowRequest::factory()->create(['status' => 'approved']);
        $subject = ['subject_id' => $closed->subject_id];
        WorkflowRequest::factory()->create([...$subject, 'status' => 'rejected']);
        WorkflowRequest::factory()->create($subject);

        $this->expectException(UniqueConstraintViolationException::class);

        WorkflowRequest::factory()->create($subject);
    }

    public function test_creation_has_an_empty_alphabetic_revision(): void
    {
        [$user,$document,$revision] = $this->example();
        $this->assertSame('A', $revision->label);
        $this->assertNull($revision->initial_reference);
        $this->assertSame([], app(RevisionStore::class)->read($revision)->sections);
    }

    public function test_publication_without_a_motive_leaves_the_revision_unpublished(): void
    {
        [$user, $document, $revision] = $this->example();

        try {
            app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: '   ');
            $this->fail('Une publication manuelle exige un motif.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('publication_comment', $exception->errors());
        }

        $this->assertSame('draft', $revision->fresh()->status);
        $this->assertNull($revision->fresh()->publication_comment);
        $this->assertNull($document->fresh()->current_published_revision_id);
    }

    public function test_new_revisions_reuse_unchanged_versions_and_preserve_the_base(): void
    {
        [$user,$document,$revision,$state] = $this->example();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $reference = $revision->initial_reference;
        $old = $revision->entries()->first()->element_version_id;
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($document, $user);
        $this->assertSame('B', $next->label);
        $this->assertSame($revision->id, $next->base_revision_id);
        $this->assertSame($old, $next->entries()->first()->element_version_id);
        $this->assertDatabaseCount('document_element_versions', 1);
        $this->assertSame($reference, $revision->fresh()->initial_reference);
    }

    public function test_go_live_publishes_the_current_draft_and_zero_atomically(): void
    {
        [$user,$document,$revision,$state] = $this->example();
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $b = app(RevisionWorkflow::class)->start($document, $user);
        app(StartProduction::class)->handle($document->project, $user);
        $zero = $document->fresh()->currentPublishedRevision;
        $this->assertSame('production', $document->project->fresh()->lifecycle);
        $this->assertSame('published', $b->fresh()->status);
        $this->assertSame('0', $zero->label);
        $this->assertSame($b->id, $zero->base_revision_id);
        $this->assertDatabaseCount('document_element_versions', 1);
    }

    public function test_a_moved_document_retains_its_numeric_history_when_the_new_project_goes_live(): void
    {
        [$user, $document] = $this->example();
        $startProduction = app(StartProduction::class);
        $startProduction->handle($document->project, $user);
        $original = $document->fresh()->currentPublishedRevision;

        $destination = Project::factory()->create();
        $document->project()->associate($destination)->save();
        $startProduction->handle($destination, $user);

        $current = $document->fresh()->currentPublishedRevision;
        $this->assertSame($original->id, $current->base_revision_id);
        $this->assertSame('1', $current->label);
        $this->assertSame($destination->id, $current->metadata_snapshot['project']['id']);
        $this->assertSame('0', $original->fresh()->label);
    }

    public function test_submitted_revision_is_read_only_until_rejected_then_can_be_resubmitted_and_approved(): void
    {
        [$user,$document,$revision,$state] = $this->example();
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        app(StartProduction::class)->handle($document->project, $user);
        $revision = app(RevisionWorkflow::class)->start($document, $user);
        $request = app(RevisionWorkflow::class)->submit($revision, $user, 'Révision prête à publier.');
        $this->assertSame('submitted', $revision->fresh()->status);
        try {
            app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
            $this->fail('Une revision soumise est non editable.');
        } catch (ValidationException) {
        }
        app(RequestWorkflow::class)->decide($request, $user, 'rejected', 'A completer');
        $this->assertSame('draft', $revision->fresh()->status);
        $again = app(RevisionWorkflow::class)->submit($revision, $user, 'Révision prête à publier.');
        app(RequestWorkflow::class)->decide($again, $user, 'approved');
        $this->assertSame('published', $revision->fresh()->status);
        $this->assertSame($revision->id, $document->fresh()->current_published_revision_id);
        $this->assertDatabaseCount('requests', 2);
        $this->assertDatabaseCount('request_events', 4);
    }

    public function test_stale_saves_and_failed_validation_leave_no_partial_data(): void
    {
        [$user,$document,$revision,$state] = $this->example();
        $bad = $state;
        $key = array_key_first($bad['sections']);
        $bad['sections'][$key]['type'] = 'unknown';
        try {
            app(SaveRevision::class)->handle($revision, $user, 0, $bad, []);
            $this->fail('Famille invalide.');
        } catch (ValidationException) {
        }
        $this->assertSame(0, $revision->fresh()->save_version);
        $this->assertDatabaseCount('document_elements', 0);
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $this->expectException(ValidationException::class);
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
    }

    public function test_version_payloads_are_immutable(): void
    {
        [$user,$document,$revision,$state] = $this->example();
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $this->expectException(\LogicException::class);
        DocumentElementVersion::first()->update(['payload' => ['label' => 'Changed']]);
    }

    public function test_failed_project_transition_rolls_back_every_publication(): void
    {
        [$user,$document,$revision] = $this->example();
        FunctionalDocument::factory()->create(['project_id' => $document->project_id]);
        try {
            app(StartProduction::class)->handle($document->project, $user);
            $this->fail('Une revision absente doit annuler toute la transaction.');
        } catch (ValidationException) {
        }
        $this->assertSame('development', $document->project->fresh()->lifecycle);
        $this->assertSame('draft', $revision->fresh()->status);
        $this->assertNull($document->fresh()->current_published_revision_id);
        $this->assertSame(1, $document->revisions()->count());
    }

    public function test_failed_publication_keeps_the_request_pending_and_official_revision_unchanged(): void
    {
        [$user,$document] = $this->example();
        app(StartProduction::class)->handle($document->project, $user);
        $official = $document->fresh()->current_published_revision_id;
        $revision = app(RevisionWorkflow::class)->start($document, $user);
        $request = app(RevisionWorkflow::class)->submit($revision, $user, 'Révision prête à publier.');
        $revision->update(['save_version' => 99]);
        try {
            app(RequestWorkflow::class)->decide($request, $user, 'approved');
            $this->fail('Une version inattendue ne doit jamais etre publiee.');
        } catch (ValidationException) {
        }
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertNull($request->fresh()->decided_at);
        $this->assertSame($official, $document->fresh()->current_published_revision_id);
        $this->assertDatabaseCount('request_events', 1);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Models\User;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\DocumentComments;
use App\Modules\FunctionalDocuments\Application\DraftContent;
use App\Modules\FunctionalDocuments\Application\DraftLock;
use App\Modules\FunctionalDocuments\Application\SaveDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentCommentThread;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentDraft;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentEquipment;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSection;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\CreateFunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Contraintes réelles de la persistance documentaire. */
class PersistentFunctionalDocumentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_project_codes_are_reusable_and_document_drafts_are_related(): void
    {
        $project = Project::factory()->create(['code' => 'P01']);
        Project::factory()->create(['code' => 'P01']);
        $draft = DocumentDraft::factory()->create();
        $this->assertNotNull($draft->document->project);
        $this->assertDatabaseCount('projects', 3);
    }

    public function test_duplicate_active_sections_are_rejected_but_deleted_sections_release_the_family(): void
    {
        $section = DocumentSection::factory()->create();
        $section->delete();
        $replacement = DocumentSection::factory()->create(['draft_id' => $section->draft_id]);
        $this->assertNotSame($section->id, $replacement->id);
        $this->expectException(QueryException::class);
        DocumentSection::factory()->create(['draft_id' => $section->draft_id]);
    }

    public function test_database_rejects_cross_draft_equipment_parents(): void
    {
        $section = DocumentSection::factory()->create();
        $other = DocumentDraft::factory()->create();
        $this->expectException(QueryException::class);
        DocumentEquipment::factory()->create(['section_id' => $section->id, 'draft_id' => $other->id]);
    }

    public function test_comment_targets_are_constrained_to_their_draft(): void
    {
        $equipment = DocumentEquipment::factory()->create();
        $other = DocumentDraft::factory()->create();
        $this->expectException(QueryException::class);
        DocumentCommentThread::factory()->create(['draft_id' => $other->id, 'equipment_id' => $equipment->id]);
    }

    public function test_saved_content_round_trips_with_a_fixed_reference_and_no_interface_markers(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        $saved = app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $reference = $saved->reference_content;
        $this->assertSame(1, $saved->version);
        $this->assertStringNotContainsString('_tracking_id', json_encode($reference));
        $tree = app(DraftContent::class)->read($saved)->toArray();
        $this->assertSame('XV-101', $tree['sections'][0]['equipments'][0]['tag']);
        $form = app(DraftContent::class)->formState($tree);
        $section = array_key_first($form['sections']);
        $equipment = array_key_first($form['sections'][$section]['data']['equipments']);
        $form['sections'][$section]['data']['equipments'][$equipment]['description'] = 'Modifié';
        $saved = app(SaveDraft::class)->handle($saved, $user, $token, 1, $form, []);
        $this->assertSame($reference, $saved->reference_content);
        $this->assertDatabaseHas('document_changes', ['draft_id' => $draft->id, 'version' => 2, 'operation' => 'modified', 'author_id' => $user->id]);
    }

    public function test_incomplete_content_is_saved_and_full_validation_reports_missing_fields(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        $section = array_key_first($state['sections']);
        $equipment = array_key_first($state['sections'][$section]['data']['equipments']);
        $state['sections'][$section]['data']['equipments'][$equipment]['tag'] = '';
        $saved = app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $this->assertSame(1, $saved->version);
        $this->expectException(ValidationException::class);
        app(DraftContent::class)->fromForm($saved, $state, [], $user, complete: true);
    }

    public function test_expired_lock_and_another_tab_cannot_overwrite_saved_content(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        $this->assertFalse(app(DraftLock::class)->acquire($draft, $user, (string) Str::uuid()));
        $draft->update(['lock_expires_at' => now()->subMinute()]);
        $this->expectException(ValidationException::class);
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
    }

    private function documentExample(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->seed(DocumentBuilderDemoSeeder::class);
        $state = Livewire::test(DocumentBuilderDemo::class)->get('data');
        $draft = DocumentDraft::factory()->create();
        $token = (string) Str::uuid();
        $this->assertTrue(app(DraftLock::class)->acquire($draft, $user, $token));

        return [$draft, $user, $token, $state];
    }

    public function test_creation_redirects_to_an_empty_persistent_composer_and_saved_sections_reopen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::factory()->create();
        Livewire::test(CreateFunctionalDocument::class)->fillForm(['project_id' => $project->id, 'title' => 'Fonctionnel réel'])
            ->call('create')->assertHasNoErrors();
        $document = FunctionalDocument::where('title', 'Fonctionnel réel')->firstOrFail();
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSuccessful()->assertSet('data.sections', [])->assertSet('canEdit', true);
        $page->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => 'valve'])
            ->call('saveDocument')->assertHasNoErrors()->assertNotified('Brouillon enregistré');
        $this->assertDatabaseHas('document_sections', ['draft_id' => $document->draft->id, 'family_code' => 'valve']);
        $page->call('releaseEditing');
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSee('Valves')->assertDontSee('data-revision="added"', false);
    }

    public function test_read_only_users_can_comment_without_owning_the_content_lock(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $other = User::factory()->create();
        $this->actingAs($other);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])->assertSet('canEdit', false);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $equipment = array_key_first($page->get('data.'.$path));
        $page->callAction(TestAction::make('comments')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->set('commentDraft.body', 'Commentaire enregistré')->call('submitComment')->assertHasNoErrors();
        $this->assertDatabaseHas('document_comment_messages', ['author_id' => $other->id, 'body' => 'Commentaire enregistré']);
        $this->assertSame(1, $draft->fresh()->version);
        $page->call('refreshComments')->assertSee('Commentaire enregistré');
    }

    public function test_invalid_content_rolls_back_the_version_content_and_journal(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        $section = array_key_first($state['sections']);
        $state['sections'][$section]['type'] = 'motor';
        try {
            app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
            $this->fail('La famille incompatible doit être refusée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }
        $this->assertSame(0, $draft->fresh()->version);
        $this->assertNull($draft->fresh()->reference_content);
        $this->assertDatabaseCount('document_sections', 0);
        $this->assertDatabaseCount('document_changes', 0);
    }

    public function test_deleted_rubrics_and_their_reference_are_restored_after_reopening(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $reference = $draft->fresh()->reference_content;
        app(DraftLock::class)->release($draft, $user, $token);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $id = $page->get('data.'.$path.'.'.$rubric.'.data._tracking_id');
        $page->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $rubric])
            ->call('saveDocument')->assertHasNoErrors()->call('releaseEditing');
        $this->assertSoftDeleted('document_rubrics', ['id' => $id]);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertSee('data-revision="deleted"', false);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $page->callAction(TestAction::make('restoreContent')->schemaComponent($path, 'form'), arguments: ['item' => $rubric])
            ->call('saveDocument')->assertHasNoErrors()->assertDontSee('data-revision="deleted"', false);
        $this->assertDatabaseHas('document_rubrics', ['id' => $id, 'deleted_at' => null]);
        $this->assertSame($reference, $draft->fresh()->reference_content);
    }

    public function test_catalogue_changes_and_removal_do_not_change_the_saved_form(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $rubric = Rubric::where('label', 'Enclavamientos')->firstOrFail();
        $definition = $rubric->definition;
        $definition['groups'][0]['label'] = 'Nouveau titre du catalogue';
        $rubric->update(['definition' => $definition]);
        Equipment::where('code', 'VALVE_DEMO')->firstOrFail()->delete();
        app(DraftLock::class)->release($draft, $user, $token);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])->assertSuccessful()
            ->assertSee('Enclavamientos')->assertDontSee('Nouveau titre du catalogue')
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertDatabaseHas('document_equipments', ['draft_id' => $draft->id, 'equipment_type_id' => null]);
    }

    public function test_a_stale_save_does_not_overwrite_the_current_version(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $this->expectException(ValidationException::class);
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
    }

    public function test_identifiers_cannot_be_copied_into_a_different_document(): void
    {
        [$draft, $user, $token, $state] = $this->documentExample();
        app(SaveDraft::class)->handle($draft, $user, $token, 0, $state, []);
        $other = DocumentDraft::factory()->create();
        $otherToken = (string) Str::uuid();
        app(DraftLock::class)->acquire($other, $user, $otherToken);
        $this->expectException(ValidationException::class);
        app(SaveDraft::class)->handle($other, $user, $otherToken, 0, $state, []);
    }

    public function test_comment_lifecycle_is_persistent_and_only_the_author_can_edit(): void
    {
        $equipment = DocumentEquipment::factory()->create();
        $author = User::factory()->create();
        $service = app(DocumentComments::class);
        $draft = $equipment->draft;
        $service->post($draft, $author, $equipment->id, null, 'Message initial');
        $thread = $draft->threads()->firstOrFail();
        $message = $thread->messages()->firstOrFail();
        $service->post($draft, $author, $equipment->id, null, 'Message corrigé', editing: [$thread->id, $message->id]);
        $this->assertNotNull($message->fresh()->edited_at);
        $reviewer = User::factory()->create();
        $service->post($draft, $reviewer, $equipment->id, null, 'Réponse', reply: $thread->id);
        $service->toggleResolution($draft, $reviewer, $thread->id);
        $this->assertSame($reviewer->id, $thread->fresh()->resolved_by);
        $service->toggleResolution($draft, $reviewer, $thread->id);
        $this->assertNull($thread->fresh()->resolved_at);
        $this->expectException(HttpException::class);
        $service->deleteMessage($draft, $reviewer, $thread->id, $message->id);
    }

    public function test_document_routes_require_authentication(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(FunctionalDocumentResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_the_real_builder_can_add_and_save_an_incomplete_equipment_and_rubric(): void
    {
        [$draft, $user, $token] = $this->documentExample();
        app(DraftLock::class)->release($draft, $user, $token);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $page->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => 'valve']);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $type = Equipment::where('code', 'VALVE_DEMO')->firstOrFail();
        $page->callAction(TestAction::make('add')->schemaComponent($path, 'form'), data: ['equipment_type_id' => $type->id])->assertHasNoErrors();
        $equipment = array_key_first($page->get('data.'.$path));
        $rubric = $type->rubrics->first();
        $page->callAction(TestAction::make('add')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['block' => 'rubric_'.$rubric->id])
            ->assertHasNoErrors()->call('saveDocument')->assertHasNoErrors();
        $this->assertDatabaseHas('document_equipments', ['draft_id' => $draft->id, 'tag' => null]);
        $this->assertDatabaseCount('document_rubrics', 1);
        $page->call('validateDocument')->assertHasErrors(['document']);
    }
}

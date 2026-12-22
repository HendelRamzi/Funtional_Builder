<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\DocumentComments;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\DocumentRevisions\Pages\ListDocumentRevisions;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\EditFunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ListFunctionalDocuments;
use App\Modules\FunctionalDocuments\Presentation\Filament\RubricHistory;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Field;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Contraintes réelles de la persistance documentaire. */
class PersistentFunctionalDocumentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_functional_document_filters_use_the_revision_opened_by_the_composer(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        $draft = app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $document = $draft->document;
        $manager = User::factory()->projectManager()->create();
        $document->project->update(['code' => 'PX-4280-LY', 'project_manager_id' => $manager->id, 'lifecycle' => 'production']);
        $document->engineers()->attach($user->id, ['assigned_by' => $user->id]);
        $published = DocumentRevision::factory()->create([
            'functional_document_id' => $document->id, 'status' => 'published', 'sequence_number' => 1, 'published_at' => now(),
        ]);
        $document->update(['current_published_revision_id' => $published->id, 'updated_at' => now()->subMonth()]);
        $equipment = app(RevisionContent::class)->read($draft)->sections[0]['equipments'][0];
        app(DocumentComments::class)->post($draft, $user, $equipment['id'], null, 'Discussion à traiter');
        $empty = FunctionalDocument::factory()->create(['updated_at' => now()->subMonth()]);

        Livewire::test(ListFunctionalDocuments::class)
            ->filterTable('project_id', [$document->project_id])->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()->filterTable('document_state', 'published')->assertCanNotSeeTableRecords([$document])
            ->resetTableFilters()->filterTable('document_state', 'empty')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$document])
            ->resetTableFilters()->filterTable('engineer', 'unassigned')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$document])
            ->resetTableFilters()->set('activeTab', 'mine')->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->set('activeTab', 'all')->filterTable('last_activity', ['period' => 'week'])->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()->filterTable('project_lifecycle', 'production')->filterTable('project_manager', $manager->id)
            ->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()->filterTable('section', ['valve'])->filterTable('open_comments')
            ->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()->filterTable('publication', 'published')->filterTable('published_at', ['period' => 'week'])
            ->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->resetTableFilters()->searchTable('PX-4280-LY')->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty])
            ->searchTable($equipment['tag'])->assertCanSeeTableRecords([$document])->assertCanNotSeeTableRecords([$empty]);

        Livewire::test(ListDocumentRevisions::class)
            ->searchTable($equipment['tag'])->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$published]);
    }

    public function test_duplicating_saved_equipment_preserves_snapshots_after_catalogue_removal(): void
    {
        [$revision, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $original = app(RevisionContent::class)->read($revision)->sections[0]['equipments'][0];
        app(DocumentComments::class)->post($revision, $user, $original['id'], null, 'Discussion originale');
        Equipment::where('code', 'VALVE_DEMO')->firstOrFail()->delete();
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $path = "sections.$section.data.equipments";
        $key = array_key_first($page->get('data.'.$path));
        $page->callAction(TestAction::make('clone')->schemaComponent($path, 'form'), arguments: ['item' => $key], data: [
            'tag' => 'XV-102', 'description' => 'Copie indépendante',
        ])->assertHasNoErrors()->call('saveDocument')->assertHasNoErrors();
        $tree = app(RevisionContent::class)->read($revision)->sections[0]['equipments'];
        $this->assertCount(2, $tree);
        $copy = collect($tree)->firstWhere('tag', 'XV-102');
        $this->assertNotSame($original['id'], $copy['id']);
        $this->assertSame($original['type'], $copy['type']);
        $this->assertSame(array_column($original['rubrics'], 'definition'), array_column($copy['rubrics'], 'definition'));
        $this->assertDatabaseCount('document_comment_threads', 1);
        $this->assertDatabaseHas('document_comment_threads', ['element_id' => $original['id']]);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id])->assertSee('XV-102')
            ->assertDontSeeHtml('data-revision="added"')->call('saveDocument')->assertHasNoErrors();
    }

    public function test_opening_a_draft_reads_each_manifest_once_and_can_open_the_rubric_editor(): void
    {
        [$first, $user, $state] = $this->documentExample();
        $first = app(SaveRevision::class)->handle($first, $user, 0, $state, []);
        $workflow = app(RevisionWorkflow::class);
        $workflow->publish($first, $user, publicationComment: 'Révision validée.');
        $draft = $workflow->start($first->document, $user);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
            $reads = collect(DB::getQueryLog())->filter(fn (array $entry): bool => preg_match('/\bfrom\s+["`]?revision_elements\b/i', $entry['query']) === 1);
            $this->assertEqualsCanonicalizing([$first->id, $draft->id], $reads->map(fn (array $entry): int => (int) $entry['bindings'][0])->values()->all());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = collect($page->get('data.'.$path))->search(fn (array $row): bool => isset($row['data']['content']['abrir']));
        $action = TestAction::make('edit')->schemaComponent($path, 'form')->arguments(['item' => $rubric]);
        $page->mountAction($action)->assertActionMounted($action);
        $block = array_values($page->get('mountedActions.0.data.content.abrir'))[0];
        $this->assertContains('Autorisation d’ouverture et mode automatique actif', array_column($block['data']['items'], 'text'));
    }

    public function test_rubric_actions_render_only_the_modal_or_the_edited_rubric_collection(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = collect($page->get('data.'.$path))->search(fn (array $row): bool => isset($row['data']['content']['abrir']));
        $edit = TestAction::make('edit')->schemaComponent($path, 'form')->arguments(['item' => $rubric]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page->mountAction($edit)->assertActionMounted($edit);
            $sql = array_column(DB::getQueryLog(), 'query');
            $this->assertSame([], array_values(preg_grep('/\bfrom\s+["`]?equipments\b/i', $sql)));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertArrayNotHasKey('html', $page->effects);
        $page->unmountAction()->assertActionNotMounted();
        $this->assertArrayNotHasKey('html', $page->effects);

        $page->mountAction($edit);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $item = array_key_first($page->get("mountedActions.0.data.content.abrir.$block.data.items"));
        $page->update(
            calls: [['method' => 'callMountedAction', 'params' => [], 'path' => '']],
            updates: ["mountedActions.0.data.content.abrir.$block.data.items.$item.text" => 'Une seule rubrique réaffichée'],
        )->assertHasNoErrors();
        $this->assertArrayNotHasKey('html', $page->effects);
        $this->assertStringContainsString('Une seule rubrique réaffichée', $page->effects['partials']['schema-component::form.'.$path]);

        $page->mountAction(TestAction::make('comments')->schemaComponent($path, 'form')->arguments(['item' => $rubric]))
            ->assertDispatched('open-modal', id: 'document-comments');
        $this->assertArrayNotHasKey('html', $page->effects);
        $this->assertArrayHasKey('document-comments-panel', $page->effects['partials']);
        $page->call('saveDocument')->assertHasNoErrors();
        $this->assertStringContainsString('Une seule rubrique réaffichée', json_encode(app(RevisionStore::class)->read($draft->fresh())->sections, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function test_a_published_revision_blocks_rubric_edits_even_for_a_super_admin(): void
    {
        [$revision, $user, $state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $args = ['record' => $revision->functional_document_id, 'revision' => $revision->id];
        $rubricAction = function ($page, string $action): TestAction {
            $section = array_key_first($page->get('data.sections'));
            $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
            $path = "sections.$section.data.equipments.$equipment.rubrics";
            $rubric = array_key_first($page->get('data.'.$path));

            return TestAction::make($action)->schemaComponent($path, 'form')->arguments(['item' => $rubric]);
        };

        $page = Livewire::test(ComposeFunctionalDocument::class, $args);
        $edit = $rubricAction($page, 'edit');
        $page->assertActionVisible($edit)->mountAction($edit)->assertActionMounted($edit);
        $content = app(RevisionContent::class);
        $before = $content->read($revision)->sections;
        $published = app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $this->assertFalse($user->can('update', $published));

        $page->call('callMountedAction')->assertHasNoErrors()->assertSet('canEdit', false)->assertActionNotMounted();

        $publishedPage = Livewire::test(ComposeFunctionalDocument::class, $args);
        $edit = $rubricAction($publishedPage, 'edit');
        $history = $rubricAction($publishedPage, 'rubricHistory');
        $publishedPage->assertSee('Lecture seule')
            ->assertActionHidden($edit)->assertActionHidden($rubricAction($publishedPage, 'delete'))->assertActionHidden('save')
            ->assertDontSeeHtml('class="fi-fo-builder-item-preview-edit-overlay"')
            ->mountAction($history)->assertActionMounted($history)
            ->unmountAction()->mountAction($edit)->assertForbidden();
        Livewire::test(ComposeFunctionalDocument::class, $args)->set('data.sections', [])->assertForbidden();
        Livewire::test(ComposeFunctionalDocument::class, $args)->call('saveDocument')->assertForbidden();
        $this->assertSame($published->save_version, $revision->fresh()->save_version);
        $this->assertSame($before, $content->read($published)->sections);

        $next = app(RevisionWorkflow::class)->start($published->document, $user);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $next->functional_document_id, 'revision' => $next->id])
            ->assertSet('canEdit', true)->assertActionVisible('save')->assertSeeHtml('class="fi-fo-builder-item-preview-edit-overlay"');
    }

    public function test_a_super_admin_can_permanently_remove_deleted_equipment_rubrics_and_lines_from_a_draft(): void
    {
        [$first, $admin, $state] = $this->documentExample();
        $section = array_key_first($state['sections']);
        $equipments = &$state['sections'][$section]['data']['equipments'];
        $extra = (string) Str::uuid();
        $equipments[$extra] = [
            ...reset($equipments), '_tracking_id' => $extra, 'tag' => 'XV-A-RETIRER', 'rubrics' => [],
        ];
        unset($equipments);
        $save = app(SaveRevision::class);
        $workflow = app(RevisionWorkflow::class);
        $first = $save->handle($first, $admin, 0, $state, []);
        $first = $workflow->publish($first, $admin, publicationComment: 'Révision validée.');
        $draft = $workflow->start($first->document, $admin);
        $store = app(RevisionStore::class);
        $content = app(RevisionContent::class);
        $tree = $store->read($draft)->toArray();
        $kept = collect($tree['sections'][0]['equipments'])->firstWhere('tag', 'XV-101');
        $listRubric = collect($kept['rubrics'])->first(fn (array $row): bool => isset($row['content']['abrir']));
        $otherRubric = collect($kept['rubrics'])->first(fn (array $row): bool => $row['id'] !== $listRubric['id']);
        $line = $listRubric['content']['abrir'][0]['data']['items'][0]['id'];
        $removed = [$extra, $otherRubric['id'], $line];
        $draft = $save->handle($draft, $admin, 0, $content->formState($tree), array_fill_keys($removed, true));

        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentPath = "sections.$sectionKey.data.equipments";
        $equipmentRows = collect($page->get('data.'.$equipmentPath));
        $equipmentKey = $equipmentRows->search(fn (array $row): bool => $row['_tracking_id'] === $kept['id']);
        $extraKey = $equipmentRows->search(fn (array $row): bool => $row['_tracking_id'] === $extra);
        $rubricsPath = "$equipmentPath.$equipmentKey.rubrics";
        $rubrics = collect($page->get('data.'.$rubricsPath));
        $rubricKey = $rubrics->search(fn (array $row): bool => $row['data']['_tracking_id'] === $listRubric['id']);
        $otherKey = $rubrics->search(fn (array $row): bool => $row['data']['_tracking_id'] === $otherRubric['id']);
        $purge = fn (string $path, string $key, string $schema = 'form'): TestAction => TestAction::make('purgeDeletedContent')
            ->schemaComponent($path, $schema)->arguments(['item' => $key]);

        $page->assertActionHidden($purge($equipmentPath, $equipmentKey))
            ->callAction($purge($equipmentPath, $extraKey))
            ->callAction($purge($rubricsPath, $otherKey))
            ->mountAction(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubricKey]);
        $group = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $items = "content.abrir.$group.data.items";
        $lineKey = collect($page->get('mountedActions.0.data.'.$items))->search(fn (array $row): bool => $row['_tracking_id'] === $line);
        $page->callAction($purge($items, $lineKey, 'mountedActionSchema0'))
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors();

        $draft->refresh();
        $this->assertEqualsCanonicalizing($removed, $draft->purged_element_ids);
        foreach ([$store->read($draft)->toArray(), $store->reference($draft)] as $composition) {
            $this->assertSame([], array_intersect($removed, array_keys($content->index($composition))));
        }
        $this->assertEqualsCanonicalizing($removed, array_values(array_intersect($removed, array_keys($content->index($store->read($first)->toArray())))));
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])->assertDontSee('XV-A-RETIRER');
    }

    public function test_permanent_removal_rejects_an_engineer_and_cannot_remove_a_section(): void
    {
        [$draft, $admin, $state] = $this->documentExample();
        $save = app(SaveRevision::class);
        $draft = $save->handle($draft, $admin, 0, $state, []);
        $engineer = User::factory()->engineer()->create();
        $draft->document->engineers()->attach($engineer, ['assigned_by' => $admin->id]);
        $tree = app(RevisionStore::class)->read($draft)->toArray();
        $section = $tree['sections'][0];
        $equipment = $section['equipments'][0];
        $form = app(RevisionContent::class)->formState($tree);

        foreach ([[$engineer, $equipment['id']], [$admin, $section['id']]] as [$actor, $id]) {
            try {
                $save->handle($draft, $actor, $draft->save_version, $form, [$id => ['_permanent_deletion' => true]]);
                $this->fail('Le retrait définitif devait être refusé.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $this->assertSame($draft->save_version, $draft->fresh()->save_version);
        $this->assertNull($draft->fresh()->purged_element_ids);
    }

    public function test_empty_automatic_rows_are_not_saved_or_recorded_as_changes(): void
    {
        [$revision, $user, $state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $reference = $revision->initial_reference;
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $rubrics = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$rubrics));
        $page->mountAction(TestAction::make('edit')->schemaComponent($rubrics, 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $path = "mountedActions.0.data.content.abrir.$block.data.items";
        $rows = $page->get($path);
        $placeholder = array_key_last($rows);
        $this->assertTrue($rows[$placeholder]['_placeholder']);
        $ghostId = $rows[$placeholder]['_tracking_id'];
        $page->call('callMountedAction')->assertHasNoErrors()->call('saveDocument')->assertHasNoErrors();
        $content = app(RevisionContent::class)->read($revision->fresh())->toArray();
        $this->assertStringNotContainsString('_placeholder', json_encode($content));
        $this->assertStringNotContainsString($ghostId, json_encode($content));
        $this->assertSame($reference, $revision->fresh()->initial_reference);
        $this->assertDatabaseMissing('document_changes', ['revision_id' => $revision->id, 'save_version' => 2]);
    }

    public function test_project_codes_are_reusable_and_document_drafts_are_related(): void
    {
        $project = Project::factory()->create(['code' => 'P01']);
        Project::factory()->create(['code' => 'P01']);
        $draft = DocumentRevision::factory()->create();
        $this->assertNotNull($draft->document->project);
        $this->assertDatabaseCount('projects', 3);
    }

    public function test_database_rejects_cross_document_versions_and_parents(): void
    {
        $revision = DocumentRevision::factory()->create();
        $other = DocumentElement::factory()->create();
        $version = DocumentElementVersion::factory()->create(['element_id' => $other->id]);
        $this->expectException(QueryException::class);
        DB::table('revision_elements')->insert(['revision_id' => $revision->id, 'functional_document_id' => $revision->functional_document_id, 'element_id' => $other->id, 'element_version_id' => $version->id, 'position' => 0]);
    }

    public function test_form_rejects_ids_embedded_in_another_documents_version(): void
    {
        $revision = DocumentRevision::factory()->create();
        $nestedId = (string) Str::uuid();
        DocumentElementVersion::factory()->create([
            'payload' => ['content' => ['group' => [['id' => $nestedId]]]],
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Un identifiant appartient à un autre fonctionnel.');

        app(RevisionContent::class)->fromForm(
            $revision,
            ['sections' => [['type' => 'valve', 'data' => ['_tracking_id' => $nestedId]]]],
            [],
            User::factory()->create(),
        );
    }

    public function test_saved_content_round_trips_with_a_fixed_reference_and_no_interface_markers(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        $saved = app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $reference = $saved->initial_reference;
        $this->assertSame(1, $saved->save_version);
        $this->assertStringNotContainsString('_tracking_id', json_encode($reference));
        $tree = app(RevisionContent::class)->read($saved)->toArray();
        $this->assertSame('XV-101', $tree['sections'][0]['equipments'][0]['tag']);
        $form = app(RevisionContent::class)->formState($tree);
        $section = array_key_first($form['sections']);
        $equipment = array_key_first($form['sections'][$section]['data']['equipments']);
        $form['sections'][$section]['data']['equipments'][$equipment]['description'] = 'Modifié';
        $saved = app(SaveRevision::class)->handle($saved, $user, 1, $form, []);
        $this->assertSame($reference, $saved->initial_reference);
        $this->assertDatabaseHas('document_changes', ['revision_id' => $draft->id, 'save_version' => 2, 'operation' => 'modified', 'author_id' => $user->id]);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertSee('Modifié')->assertDontSeeHtml('data-revision="modified"')->assertDontSee('Ancienne valeur');
    }

    public function test_incomplete_content_is_saved_and_full_validation_reports_missing_fields(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        $section = array_key_first($state['sections']);
        $equipment = array_key_first($state['sections'][$section]['data']['equipments']);
        $state['sections'][$section]['data']['equipments'][$equipment]['tag'] = '';
        $saved = app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $this->assertSame(1, $saved->save_version);
        $this->expectException(ValidationException::class);
        app(RevisionContent::class)->fromForm($saved, $state, [], $user, complete: true);
    }

    private function documentExample(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $this->seed(DocumentBuilderDemoSeeder::class);
        $state = Livewire::test(DocumentBuilderDemo::class)->get('data');
        $draft = DocumentRevision::factory()->create();

        return [$draft, $user, $state];
    }

    public function test_creation_redirects_to_an_empty_persistent_composer_and_saved_sections_reopen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);
        $project = Project::factory()->create();
        Livewire::test(CreateFunctionalDocument::class)->fillForm(['project_id' => $project->id, 'title' => 'Fonctionnel réel'])
            ->call('create')->assertHasNoErrors();
        $document = FunctionalDocument::where('title', 'Fonctionnel réel')->firstOrFail();
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSuccessful()->assertSet('data.sections', [])->assertSet('canEdit', true)
            ->assertSeeHtml('<h1 class="fi-header-heading">Fonctionnel réel</h1>')
            ->assertSeeInOrder(['Révision A', 'Brouillon', 'Enregistrement manuel', 'Historique', 'Métadonnées'])
            ->assertDontSee('Édition du brouillon')
            ->assertFormFieldExists('sections', fn (Builder $field): bool => $field->isLabelHidden())
            ->assertActionVisible('save')->assertActionVisible('history')->assertActionVisible('metadata');
        $page->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => 'valve'])
            ->assertDontSeeHtml('data-revision="added"')
            ->call('saveDocument')->assertHasNoErrors()->assertNotified('Brouillon enregistré');
        $this->assertDatabaseHas('revision_elements', ['revision_id' => $document->draft->id, 'family_key' => 'valve']);

        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])->assertSee('Valves')->assertDontSee('data-revision="added"', false);
    }

    public function test_authenticated_users_can_comment_independently_of_content_saves(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $other = User::factory()->superAdmin()->create();
        $this->actingAs($other);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])->assertSet('canEdit', true);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $equipment = array_key_first($page->get('data.'.$path));
        $page->callAction(TestAction::make('comments')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->set('commentDraft.body', 'Commentaire enregistré')->call('submitComment')->assertHasNoErrors();
        $this->assertDatabaseHas('document_comment_messages', ['author_id' => $other->id, 'body' => 'Commentaire enregistré']);
        $this->assertSame(1, $draft->fresh()->save_version);
        $page->call('refreshComments')->assertSee('Commentaire enregistré');
    }

    public function test_invalid_content_rolls_back_the_version_content_and_journal(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        $section = array_key_first($state['sections']);
        $state['sections'][$section]['type'] = 'motor';
        try {
            app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
            $this->fail('La famille incompatible doit être refusée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }
        $this->assertSame(0, $draft->fresh()->save_version);
        $this->assertNull($draft->fresh()->initial_reference);
        $this->assertDatabaseCount('revision_elements', 0);
        $this->assertDatabaseCount('document_changes', 0);
    }

    public function test_deleted_rubrics_and_their_reference_are_restored_after_reopening(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        app(RevisionWorkflow::class)->publish($draft, $user, publicationComment: 'Révision validée.');
        $draft = app(RevisionWorkflow::class)->start($draft->document, $user);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $id = $page->get('data.'.$path.'.'.$rubric.'.data._tracking_id');
        $page->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $rubric])
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertDatabaseMissing('revision_elements', ['revision_id' => $draft->id, 'element_id' => $id]);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertSeeHtml('data-rubric-status="deleted"');
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $page->callAction(TestAction::make('restoreContent')->schemaComponent($path, 'form'), arguments: ['item' => $rubric])
            ->call('saveDocument')->assertHasNoErrors()->assertDontSee('data-revision="deleted"', false);
        $this->assertDatabaseHas('revision_elements', ['revision_id' => $draft->id, 'element_id' => $id]);
    }

    public function test_revision_badges_show_the_author_and_time_of_each_saved_change(): void
    {
        [$draft, $viewer, $state] = $this->documentExample();
        $firstAuthor = User::factory()->superAdmin()->create(['name' => 'Lucie Audit']);
        $secondAuthor = User::factory()->superAdmin()->create(['name' => 'Sami Audit']);
        $draft = app(SaveRevision::class)->handle($draft, $viewer, 0, $state, []);
        app(RevisionWorkflow::class)->publish($draft, $viewer, publicationComment: 'Révision validée.');
        $draft = app(RevisionWorkflow::class)->start($draft->document, $viewer);
        $content = app(RevisionContent::class);
        $form = $content->formState($content->read($draft)->toArray());
        $section = array_key_first($form['sections']);
        $equipment = array_key_first($form['sections'][$section]['data']['equipments']);
        $path = "sections.$section.data.equipments.$equipment";
        $rubrics = data_get($form, "$path.rubrics");
        $rubric = array_key_first($rubrics);
        $deleted = array_key_last($rubrics);
        $blocks = $rubrics[$rubric]['data']['content']['abrir'];
        $block = array_key_first($blocks);
        $items = $blocks[$block]['data']['items'];
        $parent = array_key_first(array_filter($items, fn (array $row): bool => ! empty($row['children'])));
        $child = array_key_first($items[$parent]['children']);
        $childId = $items[$parent]['children'][$child]['_tracking_id'];
        $changed = "$path.rubrics.$rubric.data.content.abrir.$block.data.items.$parent.children.$child";

        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(10, 15));
        data_set($form, "$changed.text", 'Nouvelle consigne Lucie');
        data_set($form, "$path.description", 'Description révisée');
        $draft = app(SaveRevision::class)->handle($draft, $firstAuthor, 0, $form, []);

        $this->travelTo(now()->setTime(11, 45));
        $added = (string) Str::uuid();
        data_set($form, "$path.rubrics.$rubric.data.content.abrir.$block.data.items.$added", [
            '_tracking_id' => $added, 'text' => 'Nouvelle consigne Sami',
        ]);
        app(SaveRevision::class)->handle($draft, $secondAuthor, 1, $form, [$deleted => true]);

        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertSeeHtml('x-tooltip')
            ->assertSeeHtml('Lucie Audit')
            ->assertSeeHtml('Sami Audit')
            ->assertSeeHtml('data-navigation-status="modified"')
            ->assertSeeHtml('data-rubric-status="deleted"');
        $composer = $page->instance();
        $this->assertSame(
            'Lucie Audit · 14/12/2026 à 10:15 UTC',
            $composer->revisionBadgeTooltip(['_tracking_id' => $childId, 'text' => 'Nouvelle consigne Lucie'], 'modified'),
        );
        $this->assertSame('Sami Audit · 14/12/2026 à 11:45 UTC', $composer->revisionBadgeTooltip(['_tracking_id' => $added], 'added'));
        $this->assertSame('Sami Audit · 14/12/2026 à 11:45 UTC', $composer->revisionBadgeTooltip(['_tracking_id' => $deleted], 'deleted'));
        $this->assertSame(
            'Action non enregistrée',
            $composer->revisionBadgeTooltip(['_tracking_id' => $childId, 'text' => 'Brouillon différent'], 'modified'),
        );
        $this->travelBack();
    }

    public function test_rubric_history_shows_each_saved_value_and_stops_at_the_revision_being_viewed(): void
    {
        [$first, $viewer, $state] = $this->documentExample();
        $otherAuthor = User::factory()->superAdmin()->create(['name' => 'Ingénieure du journal']);
        $save = app(SaveRevision::class);
        $first = $save->handle($first, $viewer, 0, $state, []);
        app(RevisionWorkflow::class)->publish($first, $viewer, publicationComment: 'Révision validée.');
        $draft = app(RevisionWorkflow::class)->start($first->document, $viewer)->fresh();
        $content = app(RevisionContent::class);
        $form = $content->formState($content->read($draft)->toArray());
        $section = array_key_first($form['sections']);
        $equipment = array_key_first($form['sections'][$section]['data']['equipments']);
        $rubricsPath = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first(data_get($form, $rubricsPath));
        $rubricId = data_get($form, "$rubricsPath.$rubric.data._tracking_id");
        $group = "$rubricsPath.$rubric.data.content.abrir";
        $block = array_key_first(data_get($form, $group));
        $items = "$group.$block.data.items";
        $item = array_key_first(data_get($form, $items));
        $itemId = data_get($form, "$items.$item._tracking_id");

        foreach (['Consigne une', 'Consigne deux', 'Consigne trois', 'Consigne quatre'] as $index => $text) {
            data_set($form, "$items.$item.text", $text);
            $draft = $save->handle($draft, $index % 2 ? $otherAuthor : $viewer, $draft->save_version, $form, []);
        }
        $draft = $save->handle($draft, $otherAuthor, $draft->save_version, $form, [$itemId => true]);
        $draft = $save->handle($draft, $viewer, $draft->save_version, $form, []);
        $draft = $save->handle($draft, $otherAuthor, $draft->save_version, $form, [$rubricId => true]);
        $draft = $save->handle($draft, $viewer, $draft->save_version, $form, []);

        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertActionExists('history')->assertActionExists('metadata');
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $schemaPath = "sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_key_first(array_filter($page->get('data.'.$schemaPath), fn (array $row): bool => $row['data']['_tracking_id'] === $rubricId));
        $action = TestAction::make('rubricHistory')->schemaComponent($schemaPath, 'form')->arguments(['item' => $rubricKey]);
        $page->mountAction($action)
            ->assertActionMounted($action)
            ->assertMountedActionModalSee('Historique de la rubrique');
        $journal = $page->getMountedActionModalHtml();
        $this->assertStringContainsString('Ingénieure du journal', $journal);
        foreach (['Consigne une', 'Consigne deux', 'Consigne trois', 'Consigne quatre', 'Restauration', 'Suppression', 'Avant', 'Après'] as $text) {
            $this->assertStringContainsString($text, $journal);
        }

        Livewire::test(RubricHistory::class, ['revisionId' => $draft->id, 'rubricId' => $rubricId])
            ->assertSee('Page 1')->call('nextPage', 'rubricHistoryPage')->assertSee('Page 2')
            ->assertSee('Ajout')->assertDontSee('Consigne quatre');
        Livewire::test(RubricHistory::class, ['revisionId' => $first->id, 'rubricId' => $rubricId])
            ->assertSee('Ajout')->assertDontSee('Consigne quatre');
        $unrelated = DocumentRevision::factory()->create();
        Livewire::test(RubricHistory::class, ['revisionId' => $unrelated->id, 'rubricId' => $rubricId])->assertNotFound();
        $this->actingAs(User::factory()->create());
        Livewire::test(RubricHistory::class, ['revisionId' => $draft->id, 'rubricId' => $rubricId])->assertForbidden();
    }

    public function test_first_revision_deletes_saved_elements_immediately_and_does_not_reload_them(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipments = "sections.$section.data.equipments";
        $equipment = array_key_first($page->get("data.$equipments"));
        $rubrics = "$equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get("data.$rubrics"));
        $rubricId = $page->get("data.$rubrics.$rubric.data._tracking_id");

        $page->callAction(TestAction::make('delete')->schemaComponent($rubrics, 'form'), arguments: ['item' => $rubric])
            ->assertSet("data.$rubrics.$rubric", null)->assertSet('revisionDeleted', [])
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertDatabaseMissing('revision_elements', ['revision_id' => $draft->id, 'element_id' => $rubricId]);

        $section = array_key_first($page->get('data.sections'));
        $equipments = "sections.$section.data.equipments";
        $equipment = array_key_first($page->get("data.$equipments"));
        $page->callAction(TestAction::make('delete')->schemaComponent($equipments, 'form'), arguments: ['item' => $equipment])
            ->assertSet("data.$equipments", [])->assertSet('revisionDeleted', [])
            ->call('saveDocument')->assertHasNoErrors();

        $section = array_key_first($page->get('data.sections'));
        $page->assertSet("data.sections.$section.data.equipments", []);
        $page->callAction(TestAction::make('delete')->schemaComponent('sections', 'form'), arguments: ['item' => $section])
            ->assertSet('data.sections', [])->call('saveDocument')->assertHasNoErrors();

        Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])
            ->assertSet('data.sections', [])->assertSet('revisionDeleted', []);
    }

    public function test_removing_a_parent_line_in_the_first_revision_removes_its_children_after_saving(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $rubrics = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get("data.$rubrics"));
        $page->mountAction(TestAction::make('edit')->schemaComponent($rubrics, 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $list = "content.abrir.$block.data.items";
        $items = $page->get("mountedActions.0.data.$list");
        $parent = array_key_first(array_filter($items, fn (array $row): bool => ! empty($row['children'])));
        $parentId = $items[$parent]['_tracking_id'];
        $childId = reset($items[$parent]['children'])['_tracking_id'];

        $page->callAction(TestAction::make('delete')->schemaComponent($list, 'mountedActionSchema0'), arguments: ['item' => $parent])
            ->assertSet("mountedActions.0.data.$list.$parent", null)
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors();

        $content = app(RevisionContent::class);
        $saved = $content->index($content->read($draft->fresh())->toArray());
        $this->assertArrayNotHasKey($parentId, $saved);
        $this->assertArrayNotHasKey($childId, $saved);
    }

    public function test_new_catalogue_rubric_can_be_added_without_reopening_the_functional(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $type = Equipment::where('code', 'VALVE_DEMO')->firstOrFail();
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipments = "sections.$section.data.equipments";
        $saved = array_key_first($page->get("data.$equipments"));
        $page->callAction(TestAction::make('add')->schemaComponent($equipments, 'form'), data: ['equipment_type_id' => $type->id])
            ->assertHasNoErrors();
        $new = array_key_last($page->get("data.$equipments"));
        $page->assertFormFieldExists("$equipments.$new.tag", fn (Field $field): bool => $field->getStateBindingModifiers() === [])
            ->assertFormFieldExists("$equipments.$new.description", fn (Field $field): bool => $field->getStateBindingModifiers() === []);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page->set("data.$equipments.$new.tag", 'XV-NEW')
                ->set("data.$equipments.$new.description", 'Description différée');
            $this->assertEmpty(array_filter(DB::getQueryLog(), fn (array $query): bool => preg_match('/from [`"]equipments[`"]/i', $query['query'])));
        } finally {
            DB::disableQueryLog();
        }

        $rubric = Rubric::factory()->create(['label' => 'Rubrique créée pendant la saisie']);
        app(SyncEquipmentRubrics::class)->handle($type, [...$type->rubrics->modelKeys(), $rubric->id]);
        $page->call('refreshDocumentStatus')->assertSee($rubric->label)->assertSet("data.$equipments.$new.tag", 'XV-NEW');
        foreach ([$saved, $new] as $equipment) {
            $page->callAction(TestAction::make('add')->schemaComponent("$equipments.$equipment.rubrics", 'form'),
                arguments: ['block' => 'rubric_'.$rubric->id])->assertHasNoActionErrors();
        }
        $page->call('saveDocument')->assertHasNoErrors();
        $rows = app(RevisionContent::class)->read($draft->fresh())->sections[0]['equipments'];
        $this->assertCount(2, $rows);
        $this->assertSame('Description différée', collect($rows)->firstWhere('tag', 'XV-NEW')['description']);
        foreach ($rows as $equipment) {
            $this->assertContains($rubric->id, array_column($equipment['type']['rubrics'], 'id'));
            $this->assertContains((string) $rubric->id, array_column($equipment['rubrics'], 'source_key'));
        }
    }

    public function test_catalogue_changes_and_removal_do_not_change_the_saved_form(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $rubric = Rubric::where('label', 'Enclavamientos')->firstOrFail();
        $definition = $rubric->definition;
        $definition['groups'][0]['label'] = 'Nouveau titre du catalogue';
        $rubric->update(['definition' => $definition]);
        Equipment::where('code', 'VALVE_DEMO')->firstOrFail()->delete();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id])->assertSuccessful()
            ->assertSee('Enclavamientos')->assertDontSee('Nouveau titre du catalogue')
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertDatabaseHas('document_elements', ['functional_document_id' => $draft->functional_document_id, 'kind' => 'equipment', 'equipment_type_id' => null]);
    }

    public function test_a_stale_save_does_not_overwrite_the_current_version(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $this->expectException(ValidationException::class);
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
    }

    public function test_identifiers_cannot_be_copied_into_a_different_document(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $other = DocumentRevision::factory()->create();
        $otherToken = (string) Str::uuid();
        $this->expectException(ValidationException::class);
        app(SaveRevision::class)->handle($other, $user, 0, $state, []);
    }

    public function test_comment_lifecycle_is_persistent_and_only_the_author_can_edit(): void
    {
        [$draft,$author,$state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $author, 0, $state, []);
        $equipmentId = app(RevisionStore::class)->read($draft)->sections[0]['equipments'][0]['id'];
        $author = User::factory()->superAdmin()->create();
        $service = app(DocumentComments::class);

        $service->post($draft, $author, $equipmentId, null, 'Message initial');
        $thread = $draft->threads()->firstOrFail();
        $message = $thread->messages()->firstOrFail();
        $service->post($draft, $author, $equipmentId, null, 'Message corrigé', editing: [$thread->id, $message->id]);
        $this->assertNotNull($message->fresh()->edited_at);
        $reviewer = User::factory()->superAdmin()->create();
        $service->post($draft, $reviewer, $equipmentId, null, 'Réponse', reply: $thread->id);
        $service->toggleResolution($draft, $reviewer, $thread->id);
        $this->assertSame($reviewer->id, $thread->fresh()->resolved_by);
        $service->toggleResolution($draft, $reviewer, $thread->id);
        $this->assertNull($thread->fresh()->resolved_at);
        $this->expectException(HttpException::class);
        $service->deleteMessage($draft, $reviewer, $thread->id, $message->id);
    }

    public function test_a_new_revision_carries_equipment_and_rubric_discussions(): void
    {
        [$revision, $author, $state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $author, 0, $state, []);
        $equipment = app(RevisionStore::class)->read($revision)->sections[0]['equipments'][0];
        $comments = app(DocumentComments::class);
        $comments->post($revision, $author, $equipment['id'], null, 'Commentaire équipement');
        $comments->post($revision, $author, $equipment['id'], $equipment['rubrics'][0]['id'], 'Commentaire rubrique');
        $sourceRubricThread = $revision->threads()->where('element_id', $equipment['rubrics'][0]['id'])->sole();
        $comments->toggleResolution($revision, $author, $sourceRubricThread->id);

        $workflow = app(RevisionWorkflow::class);
        $workflow->publish($revision, $author, publicationComment: 'Révision validée.');
        $next = $workflow->start($revision->document, $author);
        $this->assertSame(2, $next->threads()->count());
        $rubricThread = $next->threads()->where('element_id', $sourceRubricThread->element_id)->sole();
        $this->assertNotSame($sourceRubricThread->id, $rubricThread->id);
        $this->assertEquals($sourceRubricThread->fresh()->resolved_at, $rubricThread->resolved_at);
        $this->assertSame($sourceRubricThread->context_version_id, $rubricThread->context_version_id);
        $message = $rubricThread->messages()->sole();
        $this->assertSame('Commentaire rubrique', $message->body);
        $this->assertSame($author->id, $message->author_id);
        $this->assertEquals($sourceRubricThread->messages()->sole()->created_at, $message->created_at);

        $equipmentThread = $next->threads()->where('element_id', $equipment['id'])->sole();
        $comments->post($next, $author, $equipment['id'], null, 'Suite dans le brouillon', reply: $equipmentThread->id);
        $this->assertSame(2, $equipmentThread->messages()->count());
        $this->assertSame(1, $revision->threads()->where('element_id', $equipment['id'])->sole()->messages()->count());
    }

    public function test_a_project_manager_can_move_a_document_between_managed_projects(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->projectManager()->create();
        $this->actingAs($manager);
        $source = Project::factory()->create(['project_manager_id' => $manager->id, 'code' => 'SOURCE']);
        $destination = Project::factory()->create(['project_manager_id' => $manager->id, 'code' => 'CIBLE', 'lifecycle' => 'production']);
        $other = Project::factory()->create();
        $document = FunctionalDocument::factory()->for($source)->create(['title' => 'Document à transférer']);
        $published = DocumentRevision::factory()->for($document, 'document')->create([
            'metadata_snapshot' => $document->revisionMetadata(), 'status' => 'published',
        ]);
        $draft = DocumentRevision::factory()->for($document, 'document')->create([
            'metadata_snapshot' => $document->revisionMetadata(), 'sequence_number' => 1,
        ]);

        Livewire::test(EditFunctionalDocument::class, ['record' => $document->id])
            ->assertFormSet(['project_id' => $source->id])
            ->fillForm(['project_id' => $other->id])->call('save')->assertHasFormErrors(['project_id']);
        $this->assertSame($source->id, $document->fresh()->project_id);

        Livewire::test(EditFunctionalDocument::class, ['record' => $document->id])
            ->fillForm(['project_id' => $destination->id])->call('save')->assertHasNoErrors();

        $this->assertSame($destination->id, $document->fresh()->project_id);
        $this->assertSame($destination->id, $draft->fresh()->metadata_snapshot['project']['id']);
        $this->assertSame('numeric', $draft->fresh()->numbering_scheme);
        $this->assertSame(0, $draft->fresh()->sequence_number);
        $this->assertSame($source->id, $published->fresh()->metadata_snapshot['project']['id']);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id, 'revision' => $published->id])
            ->assertSee('Ancien code projet SOURCE');
    }

    public function test_document_routes_require_authentication(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(FunctionalDocumentResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_the_real_builder_can_save_an_incomplete_equipment_with_an_empty_optional_rubric(): void
    {
        [$draft, $user] = $this->documentExample();
        $rubric = Equipment::where('code', 'VALVE_DEMO')->firstOrFail()->rubrics->first();
        $definition = $rubric->definition;
        foreach ($definition['groups'] as &$group) {
            $group['required'] = false;
        }
        unset($group);
        $rubric->update(['definition' => $definition]);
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
        $this->assertDatabaseHas('document_elements', ['functional_document_id' => $draft->functional_document_id, 'kind' => 'equipment']);
        $this->assertSame(1, DocumentElement::where('kind', 'rubric')->count());
        $page->call('validateDocument')->assertHasErrors(['document']);
    }

    public function test_validation_lists_contextual_errors_and_nonblocking_empty_descriptions(): void
    {
        [$draft, $user, $state] = $this->documentExample();
        app(SaveRevision::class)->handle($draft, $user, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$section.data.equipments"));
        $equipment = "data.sections.$section.data.equipments.$equipmentKey";
        $rubric = array_key_last($page->get("$equipment.rubrics"));
        $group = "$equipment.rubrics.$rubric.data.content.body";
        $block = array_key_first($page->get($group));
        $alarms = "$group.$block.data.alarms";
        [$first, $second] = array_keys($page->get($alarms));
        $firstId = $page->get("$alarms.$first._tracking_id");

        $page->set("$equipment.description", '')
            ->set("$alarms.$first.value", 'abc')->set("$alarms.$second.value", 'def')
            ->call('validateDocument')->assertHasErrors(['document'])
            ->assertSee('2 erreurs à corriger')->assertSee('XV-101 · Alarmas / Valeur')
            ->assertSee('1 champ facultatif vide')->assertSee('XV-101 · Description')
            ->call('locateValidationIssue', 'error', 0)
            ->assertSet('mountedActions.0.name', 'edit')
            ->assertDispatched('document-validation-focus', equipment: $equipmentKey, target: $firstId.':value', modal: true);
        $this->assertStringContainsString('data-document-validation-field="'.$firstId.':value"', $page->getMountedActionModalHtml());
        $page->call('unmountAction');

        $page->set("$alarms.$second.value", 15)->call('validateDocument')
            ->assertHasErrors(['document'])->assertSee('1 erreur à corriger');

        $page->set("$alarms.$first.value", 100)->call('validateDocument')
            ->assertHasNoErrors()->assertDontSee('erreur à corriger')
            ->assertSee('1 champ facultatif vide')->assertNotified('Contenu complet et valide');
        $page->call('saveDocument')->assertHasNoErrors();
        $this->assertNull(app(RevisionContent::class)->read($draft->fresh())->sections[0]['equipments'][0]['description']);
    }

    public function test_full_rubrics_are_shared_when_a_new_revision_has_no_content_changes(): void
    {
        [$revision,$user,$state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $before = $revision->entries()->pluck('element_version_id', 'element_id')->all();
        $count = DocumentElementVersion::count();
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $next = app(RevisionWorkflow::class)->start($revision->document, $user);
        $after = $next->entries()->pluck('element_version_id', 'element_id')->all();
        $this->assertSame($before, $after);
        $this->assertSame($count, DocumentElementVersion::count());
        $form = app(RevisionContent::class)->formState(app(RevisionStore::class)->read($next)->toArray());
        app(SaveRevision::class)->handle($next, $user, 0, $form, []);
        $this->assertSame($count, DocumentElementVersion::count());
    }

    public function test_deleted_parent_restoration_retains_its_latest_description_and_child_deletions(): void
    {
        [$revision,$user,$state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $revision = app(RevisionWorkflow::class)->start($revision->document, $user);
        $content = app(RevisionContent::class);
        $tree = $content->read($revision)->toArray();
        $sid = $tree['sections'][0]['id'];
        $eid = $tree['sections'][0]['equipments'][0]['id'];
        $rid = $tree['sections'][0]['equipments'][0]['rubrics'][0]['id'];
        $form = $content->formState($tree);
        $form['sections'][$sid]['data']['equipments'][$eid]['description'] = 'Dernière description';
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $form, [$rid => true]);
        $revision = app(SaveRevision::class)->handle($revision, $user, 1, $form, [$eid => true, $rid => true]);
        $tree = $content->read($revision)->toArray();
        $this->assertSame('Dernière description', $tree['sections'][0]['equipments'][0]['description']);
        $form = $content->formState($tree);
        $revision = app(SaveRevision::class)->handle($revision, $user, 2, $form, [$rid => true]);
        $equipment = $content->read($revision)->sections[0]['equipments'][0];
        $this->assertNull($equipment['deleted_at']);
        $this->assertNotNull($equipment['rubrics'][0]['deleted_at']);
        $this->assertSame('Dernière description', $equipment['description']);
    }

    public function test_new_revision_starts_with_clean_content_and_no_previous_red_marks(): void
    {
        [$revision,$user,$state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        $tree = app(RevisionContent::class)->read($revision)->toArray();
        $rid = $tree['sections'][0]['equipments'][0]['rubrics'][0]['id'];
        $revision = app(SaveRevision::class)->handle($revision, $user, 1, $state, [$rid => true]);
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id])
            ->assertSeeInOrder(['Lecture seule', 'Commentaires accessibles', 'Nouvelle révision', 'Historique', 'Métadonnées'])
            ->assertDontSee('Consultation du brouillon')
            ->assertActionVisible('startRevision')->assertActionHidden('save');
        $next = app(RevisionWorkflow::class)->start($revision->document, $user);
        $this->assertFalse($next->entries()->where('element_id', $rid)->exists());
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id])
            ->assertSuccessful()->assertDontSeeHtml(['data-revision="deleted"', 'data-revision="added"']);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $page->set("data.sections.$section.data.equipments.$equipment.tag", 'XV-102')
            ->assertSeeHtml('data-revision="modified"');
    }

    public function test_restoring_a_section_preserves_the_equipment_added_before_its_deletion(): void
    {
        [$revision,$user,$state] = $this->documentExample();
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $state, []);
        app(RevisionWorkflow::class)->publish($revision, $user, publicationComment: 'Révision validée.');
        $revision = app(RevisionWorkflow::class)->start($revision->document, $user);
        $content = app(RevisionContent::class);
        $tree = $content->read($revision)->toArray();
        $sid = $tree['sections'][0]['id'];
        $form = $content->formState($tree);
        $eid = (string) Str::uuid();
        $copy = reset($form['sections'][$sid]['data']['equipments']);
        $copy['_tracking_id'] = $eid;
        $copy['tag'] = 'XV-NEW';
        $copy['rubrics'] = [];
        $form['sections'][$sid]['data']['equipments'][$eid] = $copy;
        $revision = app(SaveRevision::class)->handle($revision, $user, 0, $form, []);
        $revision = app(SaveRevision::class)->handle($revision, $user, 1, $form, [$sid => true]);
        $tree = $content->read($revision)->toArray();
        $this->assertContains($eid, array_column($tree['sections'][0]['equipments'], 'id'));
        $revision = app(SaveRevision::class)->handle($revision, $user, 2, $content->formState($tree), []);
        $this->assertDatabaseHas('revision_elements', ['revision_id' => $revision->id, 'element_id' => $eid]);
    }
}

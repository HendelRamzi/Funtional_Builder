<?php

namespace Tests\Feature;

use App\Filament\Support\PrototypeRevisions;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\CreateRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\EditRubric;
use App\Modules\ContentConfiguration\Presentation\Livewire\RubricForm;
use App\Modules\FunctionalDocuments\Application\ImportWordRevision;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Application\WordExportContent;
use App\Modules\FunctionalDocuments\Application\WordImportRubricAliases;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Le caractère obligatoire est propre à chaque groupe, indépendamment de ses voisins. */
class OptionalRubricContentTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function definition(string $format, bool $required): array
    {
        return ['label' => 'Condiciones marcha-paro', 'groups' => [
            ['key' => 'marcha', 'label' => 'Marcha (AND)', 'allowed_blocks' => [$format], 'required' => true],
            ['key' => 'paro', 'label' => 'Paro (OR)', 'allowed_blocks' => [$format], 'required' => $required],
        ]];
    }

    private function content(string $format): array
    {
        return ['marcha' => [['type' => $format, 'data' => ['items' => [['text' => 'Moteur prêt']]]]],
            'paro' => [['type' => $format, 'data' => ['items' => []]]]];
    }

    #[TestWith(['bullet_list'])]
    #[TestWith(['numbered_list'])]
    #[TestWith(['nested_list'])]
    public function test_an_empty_required_list_blocks_submission_even_with_a_proposal(string $format): void
    {
        Livewire::test(RubricForm::class, ['definition' => $this->definition($format, true), 'content' => $this->content($format)])
            ->call('submit')->assertHasErrors(['data.content.paro'])
            ->assertNotDispatched('rubric-content-submitted');
    }

    #[TestWith(['bullet_list'])]
    #[TestWith(['numbered_list'])]
    #[TestWith(['nested_list'])]
    public function test_optional_lists_remain_editable_but_their_empty_proposal_does_not_block_submission(string $format): void
    {
        $page = Livewire::test(RubricForm::class, ['definition' => $this->definition($format, false), 'content' => $this->content($format)]);
        $block = array_key_first($page->get('data.content.paro'));
        $path = "data.content.paro.$block.data.items";
        $row = array_key_first($page->get($path));
        $page->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted',
            fn (string $event, array $params): bool => $params['content']['paro'][0]['data']['items'] === []);
        $page->set($path.'.'.$row.'.text', 'Demande arrêt')->call('submit')->assertHasNoErrors()
            ->assertDispatched('rubric-content-submitted', fn (string $event, array $params): bool => $params['content']['paro'][0]['data']['items'][0]['text'] === 'Demande arrêt');
    }

    #[TestWith(['alarms'])]
    #[TestWith(['parameters'])]
    #[TestWith(['timers'])]
    public function test_structured_lists_can_also_be_left_empty_when_optional(string $format): void
    {
        $definition = ['label' => 'Liste structurée', 'groups' => [[
            'key' => 'body', 'allowed_blocks' => ['bullet_list'], 'item_format' => $format, 'required' => false,
        ]]];
        Livewire::test(RubricForm::class, ['definition' => $definition])
            ->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted');
        $definition['groups'][0]['required'] = true;
        Livewire::test(RubricForm::class, ['definition' => $definition])
            ->call('submit')->assertHasErrors(['data.content.body'])->assertNotDispatched('rubric-content-submitted');
    }

    public function test_creation_and_editing_preserve_the_required_toggle_for_each_group(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $groups = array_map(fn (array $group): array => ['type' => 'group', 'data' => [...$group, 'block_type' => 'nested_list', 'max_depth' => 2, 'max_text_length' => 2000, 'item_format' => 'text']], $this->definition('nested_list', false)['groups']);
        Livewire::test(CreateRubric::class)->fillForm([
            'label' => 'Condiciones marcha-paro', 'section_scope' => 'all', 'definition' => ['groups' => $groups],
        ])->call('create')->assertHasNoFormErrors();
        $rubric = Rubric::firstOrFail();
        $this->assertFalse($rubric->definition['groups'][1]['required']);
        $page = Livewire::test(EditRubric::class, ['record' => $rubric->id]);
        $keys = array_keys($page->get('data.definition.groups'));
        $page->set('data.definition.groups.'.$keys[1].'.data.required', true)->call('save')->assertHasNoFormErrors();
        $this->assertTrue($rubric->fresh()->definition['groups'][1]['required']);
        $page->set('data.definition.groups.'.$keys[1].'.data.optional', true)->call('save')->assertHasNoFormErrors();
        $this->assertTrue($rubric->fresh()->definition['groups'][1]['optional']);
        $this->assertFalse($rubric->fresh()->definition['groups'][1]['required']);
    }

    /** @return array{DocumentRevision, User, array<string, mixed>} */
    private function documentExample(bool $required, bool $optional = false): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $actor = User::factory()->superAdmin()->create();
        $this->actingAs($actor);
        $definition = $this->definition('nested_list', $required);
        if ($optional) {
            $definition['groups'][1]['optional'] = true;
        }
        $rubric = Rubric::factory()->create(['label' => $definition['label'], 'definition' => ['groups' => $definition['groups']]]);
        $equipment = Equipment::factory()->forSection('motor')->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        $revision = DocumentRevision::factory()->create();
        $state = ['sections' => [['type' => 'motor', 'data' => ['equipments' => [[
            'equipment_type_id' => $equipment->id, 'tag' => 'M-101', 'description' => 'Moteur',
            'rubrics' => [['type' => 'rubric_'.$rubric->id, 'data' => ['rubric_id' => $rubric->id, 'content' => $this->content('nested_list')]]],
        ]]]]]];

        if ($optional) {
            unset($state['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content']['paro']);
        }

        return [$revision, $actor, PrototypeRevisions::identify($state)];
    }

    public function test_optional_subtitle_can_be_added_validated_and_removed_in_a_revision(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false, optional: true);
        $save = app(SaveRevision::class);
        $save->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));
        $page->assertDontSee('Paro (OR)')->mountAction($edit, arguments: ['item' => $rubric]);
        $this->assertSame('edit', $page->get('mountedActions.0.name'));
        $this->assertEmpty($page->get('mountedActions.0.data.content.paro'));
        $page->call('callMountedAction')->assertHasNoErrors();

        $page->mountAction($edit, arguments: ['item' => $rubric])
            ->callAction(TestAction::make('add')->schemaComponent('content.paro', 'mountedActionSchema0'), arguments: ['block' => 'nested_list'])
            ->assertHasNoActionErrors();
        $block = array_key_first($page->get('mountedActions.0.data.content.paro'));
        $row = array_key_first($page->get("mountedActions.0.data.content.paro.$block.data.items"));
        $page->call('callMountedAction')->assertHasActionErrors(['content.paro'])
            ->set("mountedActions.0.data.content.paro.$block.data.items.$row.text", 'Arrêt demandé')
            ->call('callMountedAction')->assertHasNoErrors();
        $this->assertStringContainsString('Arrêt demandé', implode('', $page->effects['partials']));
        $page->call('saveDocument')->assertHasNoErrors();

        $workflow = app(RevisionWorkflow::class);
        $workflow->publish($revision->fresh(), $actor, publicationComment: 'Sous-titre validé');
        $draft = $workflow->start($revision->document->fresh(), $actor);
        $reader = app(RevisionContent::class);
        $word = $reader->formState($reader->read($draft)->toArray());
        $wordSection = reset($word['sections']);
        $wordEquipment = reset($wordSection['data']['equipments']);
        $wordRubric = reset($wordEquipment['rubrics']);
        $optionalBlock = $wordRubric['data']['content']['paro'][0]['data']['_tracking_id'];
        unset($word['sections'][$wordSection['data']['_tracking_id']]['data']['equipments'][$wordEquipment['_tracking_id']]['rubrics'][$wordRubric['data']['_tracking_id']]['data']['content']['paro']);

        $import = app(ImportWordRevision::class);
        $document = $draft->document;
        $expected = $import->snapshot($actor, $document);
        $this->assertArrayNotHasKey($optionalBlock, $import->preview($actor, $document, $expected, $word, false)['deleted']);
        $this->assertArrayHasKey($optionalBlock, $import->preview($actor, $document, $expected, $word, true)['deleted']);

        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));
        $page->mountAction($edit, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.paro'));
        $page->callAction(TestAction::make('delete')->schemaComponent('content.paro', 'mountedActionSchema0'), arguments: ['item' => $block])
            ->assertHasNoActionErrors()
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors()
            ->call('validateDocument')->assertHasNoErrors();

        $removed = app(RevisionContent::class)->read($draft->fresh())->sections[0]['equipments'][0]['rubrics'][0]['content']['paro'][0]['data'];
        $this->assertTrue($removed['deleted_individually']);
        $this->assertNotNull($removed['items'][0]['deleted_at']);
        $this->assertSame('Arrêt demandé', $removed['items'][0]['text']);
        $store = app(RevisionStore::class);
        $current = $store->clean($store->read($draft->fresh())->toArray());
        $this->assertSame([], $current['sections'][0]['equipments'][0]['rubrics'][0]['content']['paro']);

        $reopened = Livewire::test(ComposeFunctionalDocument::class, ['record' => $draft->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($reopened->get('data.sections'));
        $reopened->mountAction($edit, arguments: ['item' => $rubric]);
        $block = array_key_first($reopened->get('mountedActions.0.data.content.paro'));
        $reopened->callAction(TestAction::make('restoreContent')->schemaComponent('content.paro', 'mountedActionSchema0'), arguments: ['item' => $block])
            ->assertHasNoActionErrors()
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors();
        $restored = app(RevisionContent::class)->read($draft->fresh())->sections[0]['equipments'][0]['rubrics'][0]['content']['paro'][0]['data'];
        $this->assertNull($restored['deleted_at'] ?? null);
        $this->assertSame($removed['id'], $restored['id']);
    }

    public function test_existing_draft_picks_up_a_new_optional_group_and_only_accepts_a_saved_alias(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));

        $catalogue = Rubric::firstOrFail();
        $definition = $catalogue->definition;
        $definition['groups'][] = ['key' => 'externo', 'label' => 'Externo', 'allowed_blocks' => ['nested_list'], 'optional' => true];
        $catalogue->update(['label' => 'Setpoint courant', 'definition' => $definition]);
        app(WordImportRubricAliases::class)->remember($actor->id, 'so4', 'motor', 'Setpoint externo', $catalogue->id);

        $page->mountAction($edit, arguments: ['item' => $rubric])
            ->assertMountedActionModalSee('Setpoint courant')
            ->assertSet('mountedActions.0.data.display_name', null)
            ->call('callSchemaComponentMethod', 'mountedActionSchema0.display_name', 'getOptionsForJs')
            ->assertReturned(fn (array $options): bool => in_array('Setpoint externo', array_column($options, 'label'), true))
            ->callAction(TestAction::make('add')->schemaComponent('content.externo', 'mountedActionSchema0'), arguments: ['block' => 'nested_list'])
            ->assertHasNoErrors();
        $block = array_key_first($page->get('mountedActions.0.data.content.externo'));
        $row = array_key_first($page->get("mountedActions.0.data.content.externo.$block.data.items"));
        $page->set("mountedActions.0.data.content.externo.$block.data.items.$row.text", 'Demande externe')
            ->set('mountedActions.0.data.display_name', 'Nom libre interdit')
            ->call('callMountedAction')->assertHasActionErrors(['display_name'])
            ->set('mountedActions.0.data.display_name', 'Setpoint externo')
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors();
        $saved = app(RevisionContent::class)->read($revision->fresh())->sections[0]['equipments'][0]['rubrics'][0];
        $this->assertSame('Setpoint externo', $saved['display_name']);
        $this->assertSame('Demande externe', $saved['content']['externo'][0]['data']['items'][0]['text']);
        $this->assertSame('Moteur prêt', $saved['content']['marcha'][0]['data']['items'][0]['text']);

        Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id])
            ->assertSee('Setpoint externo')->assertSee('Demande externe');
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_saved_setpoint_offers_an_existing_calculation_after_it_becomes_optional(bool $detachFromType): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        $catalogue = Rubric::firstOrFail();
        $definition = $catalogue->definition;
        $definition['groups'][] = ['key' => 'calculo', 'label' => 'Cálculo', 'allowed_blocks' => ['paragraph'], 'required' => false];
        $catalogue->update(['label' => 'Setpoint', 'definition' => $definition]);
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));

        $settings = Livewire::test(EditRubric::class, ['record' => $catalogue->id]);
        $group = array_keys($settings->get('data.definition.groups'))[2];
        $settings->set("data.definition.groups.$group.data.optional", true)
            ->call('save')->assertHasNoFormErrors();
        if ($detachFromType) {
            app(SyncEquipmentRubrics::class)->handle(Equipment::firstOrFail(), []);
        }

        $page->mountAction($edit, arguments: ['item' => $rubric])
            ->assertMountedActionModalSee('Ajouter « Cálculo »')
            ->callAction(TestAction::make('add')->schemaComponent('content.calculo', 'mountedActionSchema0'), arguments: ['block' => 'paragraph'])
            ->assertHasNoErrors();
        $block = array_key_first($page->get('mountedActions.0.data.content.calculo'));
        $path = "mountedActions.0.data.content.calculo.$block.data.text";
        $page->call('callMountedAction')->assertHasActionErrors(['content.calculo.'.$block.'.data.text'])
            ->set($path, 'PV * P01')
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('saveDocument')->assertHasNoErrors();
        $saved = app(RevisionContent::class)->read($revision->fresh())->sections[0]['equipments'][0]['rubrics'][0];
        $this->assertSame('PV * P01', $saved['content']['calculo'][0]['data']['text']);
        $this->assertSame('Moteur prêt', $saved['content']['marcha'][0]['data']['items'][0]['text']);

        $reopened = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($reopened->get('data.sections'));
        $reopened->mountAction($edit, arguments: ['item' => $rubric]);
        $block = array_key_first($reopened->get('mountedActions.0.data.content.calculo'));
        $reopened->assertSet("mountedActions.0.data.content.calculo.$block.data.text", 'PV * P01');
    }

    public function test_timer_modal_persists_and_clears_conditionado(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        $catalogue = Rubric::firstOrFail();
        $catalogue->update(['definition' => ['groups' => [[
            'key' => 'temporizadores', 'label' => 'Temporizadores', 'allowed_blocks' => ['bullet_list'], 'item_format' => 'timers',
        ]]]]);
        $state['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content'] = [
            'temporizadores' => [['type' => 'bullet_list', 'data' => [
                '_tracking_id' => (string) Str::uuid(), 'items' => [[
                    '_tracking_id' => (string) Str::uuid(), 'value' => '10 s', 'description' => 'Arranque', 'delay' => 5, 'condition' => 'Motor listo',
                ]],
            ]]],
        ];
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $reader = app(RevisionContent::class);
        $rendered = iterator_to_array(app(WordExportContent::class)->paragraphs($reader->read($revision->fresh())));
        $this->assertStringContainsString('activada despues de 5 s. Condicionado por Motor listo.', json_encode($rendered));
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));
        $page->mountAction($edit, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.temporizadores'));
        $row = array_key_first($page->get("mountedActions.0.data.content.temporizadores.$block.data.items"));
        $path = "mountedActions.0.data.content.temporizadores.$block.data.items.$row";
        $page->assertSet($path.'.condition_enabled', 1)->set($path.'.condition_enabled', 0)
            ->call('callMountedAction')->assertHasNoErrors()->call('saveDocument')->assertHasNoErrors();

        $item = $reader->read($revision->fresh())->sections[0]['equipments'][0]['rubrics'][0]['content']['temporizadores'][0]['data']['items'][0];
        $this->assertArrayNotHasKey('condition', $item);
        $this->assertSame(5, $item['delay']);
    }

    public function test_an_optional_paragraph_requires_text_only_after_it_is_added(): void
    {
        $definition = ['label' => 'Setpoint', 'groups' => [[
            'key' => 'calculos', 'label' => 'Cálculos', 'allowed_blocks' => ['paragraph'], 'optional' => true,
        ]]];
        $page = Livewire::test(RubricForm::class, ['definition' => $definition])
            ->call('submit')->assertHasNoErrors();
        $page->callAction(TestAction::make('add')->schemaComponent('content.calculos', 'form'), arguments: ['block' => 'paragraph'])
            ->assertHasNoActionErrors();
        $block = array_key_first($page->get('data.content.calculos'));
        $page->call('submit')->assertHasErrors(["data.content.calculos.$block.data.text"]);
        $page->set("data.content.calculos.$block.data.text", 'Limite calculée')->call('submit')->assertHasNoErrors();
    }

    private function editRubric(array $sections): array
    {
        $section = array_key_first($sections);
        $equipments = $sections[$section]['data']['equipments'];
        $equipment = array_key_first($equipments);
        $path = "sections.$section.data.equipments.$equipment.rubrics";

        return [TestAction::make('edit')->schemaComponent($path, 'form'), array_key_first($equipments[$equipment]['rubrics'])];
    }

    public function test_complete_server_validation_accepts_an_empty_optional_group(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        $report = new RevisionValidationReport;
        $tree = app(RevisionContent::class)->fromForm($revision, $state, [], $actor, complete: true, report: $report);
        $this->assertSame([], $tree->sections[0]['equipments'][0]['rubrics'][0]['content']['paro'][0]['data']['items']);
        $this->assertSame(['Paro (OR)'], array_column($report->warnings, 'label'));
    }

    public function test_an_optional_alarm_group_without_rows_does_not_require_a_unit(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        $rubric = Rubric::firstOrFail();
        $definition = $rubric->definition;
        $definition['groups'][1]['allowed_blocks'] = ['bullet_list'];
        $definition['groups'][1]['item_format'] = 'alarms';
        $rubric->update(['definition' => $definition]);
        $state['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content']['paro'] = [[
            'type' => 'bullet_list', 'data' => ['_tracking_id' => (string) Str::uuid(), 'unit' => null, 'alarms' => []],
        ]];
        $tree = app(RevisionContent::class)->fromForm($revision, $state, [], $actor, complete: true);
        $this->assertSame([], $tree->sections[0]['equipments'][0]['rubrics'][0]['content']['paro'][0]['data']['alarms']);
    }

    public function test_existing_draft_accepts_empty_alarms_after_required_content_is_disabled(): void
    {
        [$revision, $actor, $state] = $this->documentExample(true);
        $catalogue = Rubric::firstOrFail();
        $definition = $catalogue->definition;
        $definition['groups'][1]['allowed_blocks'] = ['bullet_list'];
        $definition['groups'][1]['item_format'] = 'alarms';
        $catalogue->update(['definition' => $definition]);
        $state['sections'][0]['data']['equipments'][0]['rubrics'][0]['data']['content']['paro'] = [[
            'type' => 'bullet_list', 'data' => ['_tracking_id' => (string) Str::uuid(), 'unit' => null, 'alarms' => []],
        ]];
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        [$edit, $rubric] = $this->editRubric($page->get('data.sections'));

        $settings = Livewire::test(EditRubric::class, ['record' => $catalogue->id]);
        $group = array_keys($settings->get('data.definition.groups'))[1];
        $settings->set("data.definition.groups.$group.data.required", false)
            ->call('save')->assertHasNoFormErrors();

        $page->mountAction($edit, arguments: ['item' => $rubric])
            ->call('callMountedAction')->assertHasNoActionErrors()
            ->call('validateDocument')->assertHasNoErrors()->assertSet('validationErrors', [])
            ->call('saveDocument')->assertHasNoErrors();

        $saved = app(RevisionContent::class)->read($revision->fresh())->sections[0]['equipments'][0]['rubrics'][0];
        $this->assertFalse($saved['definition']['groups'][1]['required']);
        $this->assertNull($saved['content']['paro'][0]['data']['unit']);
        $this->assertSame([], $saved['content']['paro'][0]['data']['alarms']);
    }

    public function test_complete_server_validation_rejects_an_empty_required_group(): void
    {
        [$revision, $actor, $state] = $this->documentExample(true);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Ajoutez au moins un élément actif');
        app(RevisionContent::class)->fromForm($revision, $state, [], $actor, complete: true);
    }

    public function test_the_persistent_modal_rejects_an_empty_required_list_but_the_draft_can_still_be_saved(): void
    {
        [$revision, $actor, $state] = $this->documentExample(true);
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $page->mountAction(TestAction::make('edit')->schemaComponent($path, 'form'), arguments: ['item' => $rubric]);
        $page->call('callMountedAction')->assertHasActionErrors(['content.paro']);
    }

    public function test_document_preview_hides_an_empty_optional_subtitle_and_shows_it_when_filled(): void
    {
        [$revision, $actor, $state] = $this->documentExample(false);
        app(SaveRevision::class)->handle($revision, $actor, 0, $state, []);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $revision->functional_document_id]);
        $page->assertSee('Marcha (AND)')->assertSee('Moteur prêt')->assertDontSee('Paro (OR)');
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_key_first($page->get('data.'.$path));
        $page->mountAction(TestAction::make('edit')->schemaComponent($path, 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.paro'));
        $row = array_key_first($page->get("mountedActions.0.data.content.paro.$block.data.items"));
        $page->set("mountedActions.0.data.content.paro.$block.data.items.$row.text", 'Arrêt demandé')
            ->call('callMountedAction')->assertHasNoErrors();
        $preview = $page->effects['partials']['schema-component::form.'.$path];
        $this->assertStringContainsString('Paro (OR)', $preview);
        $this->assertStringContainsString('Arrêt demandé', $preview);
    }
}

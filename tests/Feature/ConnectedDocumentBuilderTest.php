<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Filament\Support\PrototypeRevisions;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ConnectedDocumentBuilderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_equipment_copy_has_independent_content_and_tracking_identifiers(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path, $original] = $this->equipmentPath($page->get('data'));
        $collection = (string) str($path)->beforeLast('.');
        $key = (string) str($path)->afterLast('.');
        $page->callAction(TestAction::make('clone')->schemaComponent($collection, 'form'), arguments: ['item' => $key], data: [
            'tag' => 'XV-102', 'description' => 'Deuxième valve',
        ])->assertHasNoErrors();
        $items = array_values(data_get($page->get('data'), $collection));
        $this->assertCount(2, $items);
        $copy = $items[1];
        $this->assertSame('XV-102', $copy['tag']);
        $this->assertSame($original['equipment_type_id'], $copy['equipment_type_id']);
        $this->assertCount(3, $copy['rubrics']);
        $originalIds = array_keys(PrototypeRevisions::reference($original));
        $copyIds = array_keys(PrototypeRevisions::reference($copy));
        $this->assertSame([], array_intersect($originalIds, $copyIds));
        $this->assertCount(count($originalIds), $copyIds);
        $page->call('validateDocument')->assertHasNoErrors();
        $this->assertEquals($original, data_get($page->get('data'), $path));
    }

    public function test_equipment_copy_rejects_an_existing_tag(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path] = $this->equipmentPath($page->get('data'));
        $page->callAction(TestAction::make('clone')->schemaComponent((string) str($path)->beforeLast('.'), 'form'),
            arguments: ['item' => (string) str($path)->afterLast('.')], data: ['tag' => 'XV-101', 'description' => 'Copie'])
            ->assertHasErrors();
        $this->assertCount(1, data_get($page->get('data'), (string) str($path)->beforeLast('.')));
    }

    public function test_nested_modal_adds_children_next_to_the_parent_text_without_extra_cards(): void
    {
        $this->prepareExample();
        $definition = Rubric::where('label', 'Condiciones abrir-cerrar')->firstOrFail();
        $config = $definition->definition;
        foreach ($config['groups'] as &$group) {
            $group['max_depth'] = 3;
        }
        unset($group);
        $definition->update(['definition' => $config]);
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path, $equipment] = $this->equipmentPath($page->get('data'));
        $rubric = array_key_first($equipment['rubrics']);
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $list = "content.abrir.$block.data.items";
        $row = array_key_first($page->get('mountedActions.0.data.'.$list));
        $field = $list.'.'.$row.'.text';
        $page->assertDontSee('Afficher la puce')->assertDontSee('Ajouter un élément — niveau');
        $page->callAction(TestAction::make('addChild')->schemaComponent($field, 'mountedActionSchema0'))->assertHasNoErrors();
        $childrenPath = 'mountedActions.0.data.'.$list.'.'.$row.'.children';
        $children = $page->get($childrenPath);
        $this->assertCount(1, $children);
        $child = array_key_first($children);
        $page->set($childrenPath.'.'.$child.'.text', 'Condition enfant');
        $page->assertActionHidden(TestAction::make('add')->schemaComponent($list.'.'.$row.'.children', 'mountedActionSchema0'));
        $children = $page->get($childrenPath);
        $this->assertCount(2, $children);
        $second = array_key_last($children);
        $this->assertTrue($children[$second]['_placeholder']);
        $page->set($childrenPath.'.'.$second.'.text', 'Autre condition enfant');
        $this->assertCount(3, $page->get($childrenPath));
        $proposal = array_key_last($page->get($childrenPath));
        $page->set($childrenPath.'.'.$child.'.text', 'Condition enfant modifiée');
        $this->assertSame([$child, $second, $proposal], array_keys($page->get($childrenPath)));
        $page->callAction(TestAction::make('reorder')->schemaComponent($list.'.'.$row.'.children', 'mountedActionSchema0'),
            arguments: ['items' => [$proposal, $second, $child]])->assertHasNoErrors();
        $this->assertSame([$second, $child, $proposal], array_keys($page->get($childrenPath)));
        $page->callAction(TestAction::make('addChild')->schemaComponent($list.'.'.$row.'.children.'.$child.'.text', 'mountedActionSchema0'));
        $grandchildren = $page->get($childrenPath.'.'.$child.'.children');
        $this->assertCount(1, $grandchildren);
        $grandchild = array_key_first($grandchildren);
        $page->assertActionDoesNotExist(TestAction::make('addChild')->schemaComponent($list.'.'.$row.'.children.'.$child.'.children.'.$grandchild.'.text', 'mountedActionSchema0'));
        $page->set($childrenPath.'.'.$child.'.children.'.$grandchild.'.text', 'Condition petit-enfant')
            ->call('callMountedAction')->assertHasNoErrors()->assertSee('Condition petit-enfant');
        $page->call('validateDocument')->assertHasNoErrors();
    }

    public function test_copy_omits_deleted_rubrics_and_cannot_duplicate_a_deleted_equipment(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path, $original] = $this->equipmentPath($page->get('data'));
        $rubric = array_key_first($original['rubrics']);
        $collection = (string) str($path)->beforeLast('.');
        $key = (string) str($path)->afterLast('.');
        $page->callAction(TestAction::make('delete')->schemaComponent($path.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $page->callAction(TestAction::make('clone')->schemaComponent($collection, 'form'), arguments: ['item' => $key], data: [
            'tag' => 'XV-102', 'description' => 'Sans rubrique supprimée',
        ])->assertHasNoErrors();
        $items = array_values(data_get($page->get('data'), $collection));
        $this->assertCount(2, $items[1]['rubrics']);
        $page->callAction(TestAction::make('delete')->schemaComponent($collection, 'form'), arguments: ['item' => $key])
            ->assertActionHidden(TestAction::make('clone')->schemaComponent($collection, 'form'), arguments: ['item' => $key]);
    }

    public function test_navigation_has_a_desktop_index_mobile_drawer_and_escaped_equipment_markers(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class)
            ->assertSee('Sommaire')->assertSee('Rechercher un équipement')
            ->assertSee('document-index-mobile', false)
            ->assertSee('data-document-equipment-list="valve"', false);
        [$path] = $this->equipmentPath($page->get('data'));
        $page->set('data.'.$path.'.tag', '<script>alert(1)</script>')
            ->assertSee('data-tag="&lt;script&gt;alert(1)&lt;/script&gt;"', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_one_valve_uses_three_persisted_rubric_definitions_without_writing_document_content(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class)->assertSuccessful()
            ->assertSee('XV-101')->assertDontSee('XV-102')
            ->assertSee('Condiciones abrir-cerrar')->assertSee('Abrir (AND)')->assertSee('Cerrar (OR)')
            ->assertSee('Enclavamientos')->assertSee('Alarmas')
            ->assertSee('Orden desde el panel local')->assertSee('Fallo de comunicación')
            ->assertSee('AH – 100 %, activada despues de 20 s.');
        $section = array_values($page->get('data.sections'))[0];
        $equipments = array_values($section['data']['equipments']);
        $this->assertCount(1, $equipments);
        $this->assertCount(3, $equipments[0]['rubrics']);
        $before = Equipment::with('rubrics')->findOrFail($equipments[0]['equipment_type_id'])->toArray();
        $page->call('validateDocument')->assertHasNoErrors()->assertNotified('Formulaire valide');
        $this->assertSame($before, Equipment::with('rubrics')->findOrFail($equipments[0]['equipment_type_id'])->toArray());
        $this->assertDatabaseCount('equipments', 1);
        $this->assertDatabaseCount('rubrics', 7);
    }

    public function test_rubric_modal_uses_the_generator_and_accepts_an_equipment_alarm_unit(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path, $equipment] = $this->equipmentPath($page->get('data'));
        $rubrics = $equipment['rubrics'];
        $key = array_keys($rubrics)[2];
        $page->callAction(TestAction::make('edit')->schemaComponent($path.'.rubrics', 'form'), arguments: ['item' => $key], data: [
            'content' => ['body' => [['type' => 'bullet_list', 'data' => [
                'unit' => 'bar', 'alarms' => [['code' => 'AH', 'value' => 5, 'delay_enabled' => 1, 'delay' => 20]],
            ]]]],
        ])->assertHasNoErrors();
        $updated = data_get($page->get('data'), $path.'.rubrics.'.$key.'.data');
        $this->assertSame(5, (int) array_values(array_values($updated['content']['body'])[0]['data']['alarms'])[0]['value']);
        $this->assertNotNull(data_get($page->get('data'), $path.'.rubrics.'.$key.'.data.rubric_id'));
        $page->assertSee('AH – 5 bar, activada despues de 20 s.')->call('validateDocument')->assertHasNoErrors();

        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.rubrics', 'form'), arguments: ['item' => $key]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $alarm = array_key_first($page->get("mountedActions.0.data.content.body.$block.data.alarms"));
        $page->set("mountedActions.0.data.content.body.$block.data.alarms.$alarm.delay_enabled", 0)
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('AH – 5 bar')->assertDontSee('activada despues de 20 s.');
    }

    public function test_an_admin_definition_change_is_used_when_the_page_is_reopened(): void
    {
        $this->prepareExample();
        $rubric = Rubric::where('label', 'Enclavamientos')->firstOrFail();
        $definition = $rubric->definition;
        $definition['groups'][0]['label'] = 'Sécurités configurées';
        $rubric->update(['definition' => $definition]);

        Livewire::test(DocumentBuilderDemo::class)->assertSee('Sécurités configurées');
    }

    public function test_associations_are_read_in_the_order_configured_by_the_admin(): void
    {
        $this->prepareExample();
        $type = Equipment::where('code', 'VALVE_DEMO')->firstOrFail();
        $ids = $type->rubrics->modelKeys();
        app(SyncEquipmentRubrics::class)->handle($type, array_reverse($ids));
        $page = Livewire::test(DocumentBuilderDemo::class);
        [, $equipment] = $this->equipmentPath($page->get('data'));

        $this->assertSame(array_map(fn (int $id): string => 'rubric_'.$id, array_reverse($ids)), array_column(array_values($equipment['rubrics']), 'type'));
    }

    public function test_reloading_the_page_discards_in_memory_edits(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path] = $this->equipmentPath($page->get('data'));
        $page->set('data.'.$path.'.tag', 'XV-TEMP');

        Livewire::test(DocumentBuilderDemo::class)->assertSee('XV-101')->assertDontSee('XV-TEMP');
    }

    public function test_new_equipment_loads_its_type_rubrics_from_the_catalogue(): void
    {
        $this->prepareExample();
        $type = Equipment::where('code', 'VALVE_DEMO')->firstOrFail();
        $page = Livewire::test(DocumentBuilderDemo::class)->assertDontSee('data-rubric-status="added"', false);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $page->callAction(TestAction::make('add')->schemaComponent($path, 'form'), data: ['equipment_type_id' => $type->id])->assertHasNoActionErrors();
        $equipmentKey = array_key_last($page->get('data.'.$path));
        $page->assertFormFieldExists($path.'.'.$equipmentKey.'.equipment_type_id', fn ($field): bool => $field instanceof Hidden);

        $equipment = $page->get('data.'.$path.'.'.$equipmentKey);
        $this->assertSame([], $equipment['rubrics']);
        // Les rubriques restent proposées à l'ajout, sans être attribuées automatiquement.
        $first = $type->rubrics->first();
        $original = array_values($page->get('data.'.$path))[0];
        $rubricData = array_values($original['rubrics'])[0]['data'];
        unset($rubricData['_tracking_id']);
        $page->callAction(TestAction::make('add')->schemaComponent($path.'.'.$equipmentKey.'.rubrics', 'form'), arguments: ['block' => 'rubric_'.$first->id], data: $rubricData)
            ->assertHasNoActionErrors()
            ->assertSee('data-rubric-status="added"', false)
            ->assertSee('Ajouté');
        $this->assertCount(1, $page->get('data.'.$path.'.'.$equipmentKey.'.rubrics'));
        $this->assertDatabaseCount('equipments', 1);
    }

    private function prepareExample(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->seed(DocumentBuilderDemoSeeder::class);
    }

    public function test_insert_between_is_unavailable_and_collapse_controls_have_clear_labels(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        [$path, $equipment] = $this->equipmentPath($page->get('data'));
        $section = array_key_first($page->get('data.sections'));
        $rubric = array_key_first($equipment['rubrics']);
        $page->assertActionHidden(TestAction::make('addBetween')->schemaComponent('sections', 'form'), arguments: ['afterItem' => $section, 'block' => 'motor'])
            ->assertActionHidden(TestAction::make('addBetween')->schemaComponent($path.'.rubrics', 'form'), arguments: ['afterItem' => $rubric, 'block' => $equipment['rubrics'][$rubric]['type']])
            ->assertSee('Tout réduire')->assertSee('Tout déplier');
    }

    public function test_equipment_is_not_added_until_a_type_is_selected(): void
    {
        $this->prepareExample();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $action = TestAction::make('add')->schemaComponent($path, 'form');
        $page->mountAction($action);
        $this->assertNotEmpty($page->get('mountedActions'));
        $this->assertCount(1, $page->get('data.'.$path));
        $page->call('unmountAction');
        $this->assertCount(1, $page->get('data.'.$path));
        $page->callAction($action, data: [])->assertHasActionErrors(['equipment_type_id' => 'required']);
        $this->assertCount(1, $page->get('data.'.$path));
    }

    public function test_a_motor_type_cannot_be_added_to_the_valves_section(): void
    {
        $this->prepareExample();
        $motor = Equipment::factory()->forFamily(EquipmentFamily::Motor)->create();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $page->callAction(TestAction::make('add')->schemaComponent($path, 'form'), data: ['equipment_type_id' => $motor->id])
            ->assertHasActionErrors(['equipment_type_id']);
        $this->assertCount(1, $page->get('data.'.$path));
    }

    /** @return array{string, array<string, mixed>} */
    private function equipmentPath(array $data): array
    {
        $section = array_key_first($data['sections']);
        $equipment = array_key_first($data['sections'][$section]['data']['equipments']);

        return ['sections.'.$section.'.data.equipments.'.$equipment, $data['sections'][$section]['data']['equipments'][$equipment]];
    }
}

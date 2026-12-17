<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Database\Seeders\DocumentBuilderDemoSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Le suivi reste un essai sans sauvegarde de document. */
class DocumentRevisionTrackingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_new_equipment_is_marked_added_then_disappears_when_cancelled(): void
    {
        [$page, $path, $equipment] = $this->example();
        $initial = $page->get('data.'.$path.'.'.$equipment);
        $this->assertArrayHasKey($initial['_tracking_id'], $page->get('revisionReference'));
        $page->callAction(TestAction::make('add')->schemaComponent($path, 'form'), data: ['equipment_type_id' => $initial['equipment_type_id']]);
        $newKey = array_key_last($page->get('data.'.$path));
        $this->assertSame($initial['equipment_type_id'], $page->get('data.'.$path.'.'.$newKey.'.equipment_type_id'));
        $page->set('data.'.$path.'.'.$newKey.'.tag', 'XV-NEW')->set('data.'.$path.'.'.$newKey.'.description', 'Nouvelle vanne')
            ->assertSee('data-equipment-status="added"', false)->assertSee('Ajouté')
            ->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $newKey])
            ->assertDontSee('data-equipment-status="added"', false);
        $this->assertCount(1, $page->get('data.'.$path));
        $this->assertSame([], $page->get('revisionDeleted'));
    }

    public function test_equipment_deletion_preserves_content_comments_and_nested_rubric_deletions_on_restore(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $rubricsPath = $path.'.'.$equipment.'.rubrics';
        $page->callAction(TestAction::make('comments')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric])
            ->set('commentDraft.body', 'Vérifier')->call('submitComment');
        $page->callAction(TestAction::make('delete')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric])
            ->assertSee('data-revision="deleted"', false);
        $rubricId = $page->get('data.'.$rubricsPath.'.'.$rubric.'.data._tracking_id');
        $page->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->assertSeeHtmlInOrder(['data-equipment-status="deleted"', '<del>XV-101 — Valve simple — arrivée d’eau</del>', 'Supprimé']);
        $this->assertCount(1, $page->get('data.'.$path));
        $this->assertSame(['open' => 1, 'resolved' => 0], $page->instance()->commentCounts($equipment, aggregate: true));
        $page->set('data.'.$path.'.'.$equipment.'.tag', 'INJECTED');
        $this->assertSame('XV-101', $page->get('data.'.$path.'.'.$equipment.'.tag'));
        $initialId = $page->get('data.'.$path.'.'.$equipment.'._tracking_id');
        $page->set('data.'.$path.'.'.$equipment.'._tracking_id', 'forged');
        $this->assertSame($initialId, $page->get('data.'.$path.'.'.$equipment.'._tracking_id'));
        $page->callAction(TestAction::make('restoreContent')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->assertHasNoErrors()->assertDontSeeHtml('data-equipment-status="deleted"');
        $this->assertCount(1, $page->get('revisionDeleted'));
        $this->assertArrayHasKey($rubricId, $page->get('revisionDeleted'));
        $page->assertActionHidden(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric]);
        $page->callAction(TestAction::make('restoreContent')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric])
            ->assertSet('revisionDeleted', []);
    }

    public function test_nested_line_modifications_compare_the_initial_text_to_the_latest_and_cancel_does_not_change_the_document(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $action = TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form');
        $page->mountAction($action, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $row = array_key_first($page->get("mountedActions.0.data.content.abrir.$block.data.items"));
        $modalPath = "mountedActions.0.data.content.abrir.$block.data.items.$row.text";
        $original = $page->get($modalPath);
        $page->set($modalPath, 'Version intermédiaire')->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('data-revision="modified"', false)->assertSee($original)->assertSee('Version intermédiaire');
        $page->mountAction($action, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $row = array_key_first($page->get("mountedActions.0.data.content.abrir.$block.data.items"));
        $modalPath = "mountedActions.0.data.content.abrir.$block.data.items.$row.text";
        $page->set($modalPath, 'Dernière version')->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('Dernière version')->assertDontSee('Version intermédiaire');
        $page->mountAction($action, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $row = array_key_first($page->get("mountedActions.0.data.content.abrir.$block.data.items"));
        $modalPath = "mountedActions.0.data.content.abrir.$block.data.items.$row.text";
        $page->set($modalPath, 'Annulé')->call('unmountAction')->assertDontSee('Annulé')->assertSee('Dernière version');
        $page->mountAction($action, arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $row = array_key_first($page->get("mountedActions.0.data.content.abrir.$block.data.items"));
        $page->set("mountedActions.0.data.content.abrir.$block.data.items.$row.text", $original)
            ->call('callMountedAction')->assertHasNoErrors()->assertDontSee('data-revision="modified"', false);
    }

    public function test_deleting_a_nested_line_is_restorable_without_requiring_the_unused_proposal(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $listPath = "content.abrir.$block.data.items";
        $row = array_key_first($page->get('mountedActions.0.data.'.$listPath));
        $id = $page->get('mountedActions.0.data.'.$listPath.'.'.$row.'._tracking_id');
        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $row]);
        $this->assertArrayHasKey($id, $page->get('revisionDeleted'));
        $page->callAction(TestAction::make('restoreContent')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $row]);
        $this->assertArrayNotHasKey($id, $page->get('revisionDeleted'));
        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $row])
            ->call('callMountedAction')->assertHasNoErrors();
        $this->assertArrayHasKey($id, $page->get('revisionDeleted'));
    }

    public function test_deleted_nested_branch_preserves_its_children_in_one_highlight(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $listPath = "content.abrir.$block.data.items";
        $items = $page->get('mountedActions.0.data.'.$listPath);
        $parent = collect($items)->search(fn (array $item): bool => ! empty(NormalizeListInput::clean($item['children'] ?? [])));
        $child = array_values($items[$parent]['children'])[0]['text'];

        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $parent])
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSeeHtmlInOrder(['class="rubric-deleted-branch"', 'Supprimé', '<del data-revision="deleted">'.e($child).'</del>']);
    }

    public function test_alarm_change_compares_complete_lines_including_the_unit_and_delay(): void
    {
        [$page, $path, $equipment] = $this->example();
        $rubrics = $page->get('data.'.$path.'.'.$equipment.'.rubrics');
        $rubric = array_key_last($rubrics);
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $alarm = array_key_first($page->get("mountedActions.0.data.content.body.$block.data.alarms"));
        $page->set("mountedActions.0.data.content.body.$block.data.unit", 'bar')
            ->set("mountedActions.0.data.content.body.$block.data.alarms.$alarm.value", 5)
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('AH – 100 %, activada despues de 20 s.')->assertSee('AH – 5 bar, activada despues de 20 s.')
            ->assertSee('data-revision="modified"', false)
            ->assertSee('Modifié')->assertSeeHtmlInOrder(['Ancienne valeur', 'AH – 100 %, activada despues de 20 s.', 'Nouvelle valeur', 'AH – 5 bar, activada despues de 20 s.']);
    }

    public function test_deleted_lines_keep_their_original_text_when_a_replacement_is_saved(): void
    {
        [$page, $path, $equipment, $rubric] = $this->example();
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.abrir'));
        $listPath = "content.abrir.$block.data.items";
        $items = $page->get('mountedActions.0.data.'.$listPath);
        $row = array_key_first($items);
        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $row]);
        $new = array_key_last($page->get('mountedActions.0.data.'.$listPath));
        $page->set('mountedActions.0.data.'.$listPath.'.'.$row.'.text', 'Modification interdite')
            ->set('mountedActions.0.data.'.$listPath.'.'.$new.'.text', 'Condition de remplacement')
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee('data-revision="deleted"', false)->assertSee('data-revision="added"', false)
            ->assertSee('Supprimé')->assertSee('Ajouté')
            ->assertSee('Condition de remplacement')->assertDontSee('Modification interdite')
            ->call('validateDocument')->assertHasNoErrors();
        $saved = array_values($page->get('data.'.$path.'.'.$equipment.'.rubrics.'.$rubric.'.data.content.abrir'))[0]['data']['items'];
        $this->assertCount(count(NormalizeListInput::clean(['items' => $items])['items']) + 1, NormalizeListInput::clean(['items' => $saved])['items']);
    }

    public function test_deleted_alarm_codes_can_be_reused_without_counting_deleted_rows_as_active(): void
    {
        [$page, $path, $equipment] = $this->example();
        $rubric = array_key_last($page->get('data.'.$path.'.'.$equipment.'.rubrics'));
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $listPath = "content.body.$block.data.alarms";
        $alarm = array_key_first($page->get('mountedActions.0.data.'.$listPath));
        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $alarm])
            ->callAction(TestAction::make('add')->schemaComponent($listPath, 'mountedActionSchema0'));
        $new = array_key_last($page->get('mountedActions.0.data.'.$listPath));
        $page->set('mountedActions.0.data.'.$listPath.'.'.$new.'.code', 'AH')
            ->set('mountedActions.0.data.'.$listPath.'.'.$new.'.value', 50)
            ->call('callMountedAction')->assertHasNoErrors()->assertSee('AH – 50 %')
            ->call('validateDocument')->assertHasNoErrors();
    }

    public function test_a_deleted_equipment_cannot_receive_new_rubrics(): void
    {
        [$page, $path, $equipment] = $this->example();
        $block = array_values($page->get('data.'.$path.'.'.$equipment.'.rubrics'))[0]['type'];
        $page->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $equipment])
            ->assertActionHidden(TestAction::make('add')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['block' => $block]);
    }

    #[TestWith(['paragraph', 'text'])]
    #[TestWith(['bullet_list', 'text'])]
    #[TestWith(['numbered_list', 'text'])]
    #[TestWith(['bullet_list', 'parameters'])]
    #[TestWith(['bullet_list', 'timers'])]
    public function test_all_configured_text_formats_compare_against_the_same_initial_reference(string $blockType, string $itemFormat): void
    {
        [$page, $path, $equipment, $rubric] = $this->example([$blockType, $itemFormat]);
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $blockPath = "mountedActions.0.data.content.body.$block.data";
        if ($blockType === 'paragraph') {
            $fieldPath = $blockPath.'.text';
        } else {
            $row = array_key_first($page->get($blockPath.'.items'));
            $fieldPath = $blockPath.'.items.'.$row.'.'.($itemFormat === 'text' ? 'text' : 'description');
        }
        $original = $page->get($fieldPath);
        $page->set($fieldPath, 'Description corrigée')->call('callMountedAction')->assertHasNoErrors()
            ->assertSee($original)->assertSee('Description corrigée')->assertSee('data-revision="modified"', false)
            ->call('validateDocument')->assertHasNoErrors();
    }

    public function test_section_deletion_is_reversible_and_reset_discards_reference_and_tracking_changes(): void
    {
        [$page] = $this->example();
        $section = array_key_first($page->get('data.sections'));
        $page->callAction(TestAction::make('delete')->schemaComponent('sections', 'form'), arguments: ['item' => $section])
            ->assertSee('data-revision="deleted"', false);
        $this->assertCount(1, $page->get('revisionDeleted'));
        $page->callAction(TestAction::make('restoreContent')->schemaComponent('sections', 'form'), arguments: ['item' => $section])
            ->assertSet('revisionDeleted', []);
        $page->callAction('resetDemo')->assertSet('revisionDeleted', [])->assertDontSee('data-revision="added"', false);
    }

    /** Même catalogue et même utilisateur que l'interface de test. */
    #[TestWith(['parameters', 'P'])]
    #[TestWith(['timers', 'T'])]
    public function test_structured_codes_follow_active_order_and_skip_deleted_lines(string $format, string $prefix): void
    {
        [$page, $path, $equipment, $rubric] = $this->example(['bullet_list', $format]);
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $listPath = "content.body.$block.data.items";
        $original = array_key_first($page->get('mountedActions.0.data.'.$listPath));
        $page->callAction(TestAction::make('add')->schemaComponent($listPath, 'mountedActionSchema0'));
        $new = array_key_last($page->get('mountedActions.0.data.'.$listPath));
        $page->set('mountedActions.0.data.'.$listPath.'.'.$new.'.value', '20 s')
            ->set('mountedActions.0.data.'.$listPath.'.'.$new.'.description', 'Deuxième durée')
            ->callAction(TestAction::make('reorder')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['items' => [$new, $original]])
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSee($prefix.'01 - 20 s - Deuxième durée')->assertSee($prefix.'02 - 10 s - Durée de démonstration');
        $page->mountAction(TestAction::make('edit')->schemaComponent($path.'.'.$equipment.'.rubrics', 'form'), arguments: ['item' => $rubric]);
        $block = array_key_first($page->get('mountedActions.0.data.content.body'));
        $listPath = "content.body.$block.data.items";
        $original = array_key_last($page->get('mountedActions.0.data.'.$listPath));
        $page->callAction(TestAction::make('delete')->schemaComponent($listPath, 'mountedActionSchema0'), arguments: ['item' => $original])
            ->call('callMountedAction')->assertHasNoErrors()->call('validateDocument')->assertHasNoErrors()
            ->assertSee($prefix.'01 - 20 s - Deuxième durée');
    }

    /** Même catalogue et même utilisateur que l'interface de test. */
    private function example(?array $format = null): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->seed(DocumentBuilderDemoSeeder::class);
        if ($format !== null) {
            $rubric = Rubric::factory()->create(['label' => 'Format de test', 'definition' => ['groups' => [[
                'key' => 'body', 'label' => null, 'allowed_blocks' => [$format[0]], 'item_format' => $format[1],
                'required' => true, 'max_depth' => 2, 'max_text_length' => 2000,
            ]]]]);
            Equipment::where('code', 'VALVE_DEMO')->firstOrFail()->rubrics()->sync([$rubric->id => ['position' => 1]]);
        }
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $path = 'sections.'.$section.'.data.equipments';
        $equipment = array_key_first($page->get('data.'.$path));
        $rubric = array_key_first($page->get('data.'.$path.'.'.$equipment.'.rubrics'));

        return [$page, $path, $equipment, $rubric];
    }
}

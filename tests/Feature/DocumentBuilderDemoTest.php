<?php

namespace Tests\Feature;

use App\Filament\Pages\LegacyDocumentBuilderDemo as DocumentBuilderDemo;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentBuilderDemoTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** La page de test reste derrière l’authentification du panneau. */
    public function test_guests_are_redirected_to_the_panel_login(): void
    {
        $this->get('/admin/document-builder-demo')->assertRedirect('/admin/login');
    }

    /** Compte administrateur explicite pour tester le prototype protégé. */
    private function signIn(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    public function test_the_page_groups_two_valves_with_both_marcha_paro_formats(): void
    {
        $this->signIn();

        $page = Livewire::test(DocumentBuilderDemo::class)
            ->assertSuccessful()
            ->assertSee('XV-101')
            ->assertSee('XV-102')
            ->assertSee('Marcha-paro')
            ->assertSee('Absence de défaut local')
            ->assertSee('Alarmas')
            ->assertSee('AH – 100 %')
            ->assertSee('AH – 100 %, activada despues de 20 s.')
            ->assertSee('Ouverture sur demande de la séquence automatique');

        $state = $page->get('data');
        $sections = array_values($state['sections']);
        $this->assertCount(1, $sections);
        $this->assertSame('valve', $sections[0]['type']);
        $equipments = array_values($sections[0]['data']['equipments']);
        $this->assertCount(2, $equipments);
        $this->assertSame(['tag', 'description', 'rubrics', '_revision', '_restore_revision'], array_keys($equipments[0]));
        $this->assertCount(5, $equipments[0]['rubrics']);
        $firstRubrics = array_values($equipments[0]['rubrics']);
        $secondRubrics = array_values($equipments[1]['rubrics']);
        $nested = array_values($firstRubrics[1]['data']['content'])[1];
        $simple = array_values($secondRubrics[1]['data']['content'])[0];
        $this->assertSame('nested_list', $nested['type']);
        $items = array_values($nested['data']['items']);
        $this->assertCount(2, $items);
        $sublist = array_values($items[0]['children']);
        $this->assertSame('OR', $sublist[0]['text']);
        $this->assertFalse($sublist[0]['show_bullet']);
        $this->assertCount(2, $sublist[0]['children']);
        $this->assertSame('bullet_list', $simple['type']);
        $this->assertCount(3, $simple['data']['items']);
    }

    public function test_the_demo_can_be_validated_without_a_database(): void
    {
        $this->signIn();

        Livewire::test(DocumentBuilderDemo::class)
            ->call('validateDocument')
            ->assertHasNoErrors()
            ->assertNotified('Formulaire valide');
    }

    /** Exerce la vraie action d’édition du Builder et la restitution de l’aperçu. */
    public function test_a_marcha_paro_rubric_can_be_edited_in_a_modal(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipments = $page->get("data.sections.$sectionKey.data.equipments");
        $equipmentKey = array_key_first($equipments);
        $rubricKey = array_keys($equipments[$equipmentKey]['rubrics'])[1];
        $content = [[
            'type' => 'nested_list',
            'data' => ['items' => [[
                'text' => 'Conditions modifiées pour le test',
                'children' => [['text' => 'Autorisation distante confirmée']],
            ]]],
        ]];

        $page->callAction(
            TestAction::make('edit')->schemaComponent("sections.$sectionKey.data.equipments.$equipmentKey.rubrics", 'form'),
            data: ['content' => $content],
            arguments: ['item' => $rubricKey],
        )
            ->assertHasNoErrors()
            ->call('validateDocument')
            ->assertHasNoErrors();

        $updated = $page->get("data.sections.$sectionKey.data.equipments.$equipmentKey.rubrics.$rubricKey.data.content");
        $groups = array_values(array_values($updated)[0]['data']['items']);
        $this->assertSame('Conditions modifiées pour le test', $groups[0]['text']);
        $this->assertSame('Autorisation distante confirmée', array_values($groups[0]['children'])[0]['text']);
    }

    public function test_a_missing_equipment_tag_is_rejected_when_validating(): void
    {
        $this->signIn();

        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $path = "data.sections.$sectionKey.data.equipments.$equipmentKey.tag";

        $page->set($path, '')
            ->call('validateDocument')
            ->assertHasErrors([$path => 'required'])
            ->assertNotNotified();
    }

    public function test_a_motor_section_can_be_added_without_a_type_field_on_its_equipment(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class)
            ->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => 'motor'])
            ->assertHasNoErrors();
        $sections = $page->get('data.sections');
        $key = array_key_last($sections);
        $this->assertSame('motor', $sections[$key]['type']);

        $page->callAction(TestAction::make('add')->schemaComponent("sections.$key.data.equipments", 'form'))
            ->assertHasNoErrors();
        $equipment = array_values($page->get("data.sections.$key.data.equipments"))[0];
        $this->assertArrayNotHasKey('type', $equipment);
        $this->assertSame(['generalites', 'marcha_paro', 'commande', 'alarmes', 'enclavements'], array_column(array_values($equipment['rubrics']), 'type'));
    }

    public function test_rubric_reordering_is_rejected_on_the_server(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $path = "data.sections.$sectionKey.data.equipments.$equipmentKey.rubrics";

        $page->set($path, array_reverse($page->get($path), true))
            ->call('validateDocument')
            ->assertHasErrors([$path])
            ->assertNotNotified();
    }

    public function test_an_equipment_cannot_override_its_section_type(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $path = "data.sections.$sectionKey.data.equipments.$equipmentKey";

        $page->set($path.'.type', 'motor')->call('validateDocument')
            ->assertHasErrors([$path => 'array'])->assertNotNotified();
    }

    public function test_alarms_can_be_edited_in_a_modal_and_keep_the_exact_output_format(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get('data.'.$rubricsPath))[3];
        $alarms = [
            ['code' => 'AH', 'value' => 100, 'delay' => 20],
            ['code' => 'AL', 'value' => 15, 'delay' => null],
            ['code' => 'WH', 'value' => 90, 'delay' => 0],
            ['code' => 'WL', 'value' => 20.5, 'delay' => null],
        ];

        $page->callAction(
            TestAction::make('edit')->schemaComponent($rubricsPath, 'form'),
            data: ['alarms' => $alarms], arguments: ['item' => $rubricKey],
        )->assertHasNoErrors()->call('validateDocument')->assertHasNoErrors();

        $updated = $page->get("data.$rubricsPath.$rubricKey.data");
        $html = view('filament.pages.partials.document-rubric-preview', $updated)->render();
        $this->assertStringContainsString('<li>AH – 100 %, activada despues de 20 s.</li>', $html);
        $this->assertStringContainsString('<li>AL – 15 %</li>', $html);
        $this->assertStringContainsString('<li>WH – 90 %, activada despues de 0 s.</li>', $html);
        $this->assertStringContainsString('<li>WL – 20.5 %</li>', $html);
    }

    #[TestWith(['value', 'invalide', 'numeric'])]
    #[TestWith(['value', '', 'required'])]
    #[TestWith(['code', 'HH', 'in'])]
    #[TestWith(['code', 'AL', null])]
    #[TestWith(['delay', -1, 'min'])]
    public function test_invalid_alarm_settings_are_rejected(string $field, mixed $value, ?string $rule): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "data.sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get($rubricsPath))[3];
        $alarmsPath = "$rubricsPath.$rubricKey.data.alarms";
        $alarmKey = array_key_first($page->get($alarmsPath));

        $path = "$alarmsPath.$alarmKey.$field";
        // Filament vérifie les doublons via une règle personnalisée sans nom Laravel.
        $page->set($path, $value)->call('validateDocument')
            ->assertHasErrors($rule === null ? [$path] : [$path => $rule])->assertNotNotified();
    }

    /** Exerce un vrai chemin Livewire profond, comme la saisie dans le navigateur. */
    public function test_second_level_list_items_remain_editable_under_a_section(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "data.sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get($rubricsPath))[1];
        $contentPath = "$rubricsPath.$rubricKey.data.content";
        $contentKey = array_keys($page->get($contentPath))[1];
        $itemsPath = "$contentPath.$contentKey.data.items";
        $itemKey = array_key_first($page->get($itemsPath));
        $childrenPath = "$itemsPath.$itemKey.children";
        $childKey = array_key_first($page->get($childrenPath));
        $path = "$childrenPath.$childKey.text";

        $page->set($path, 'Autorisation modifiée depuis un champ imbriqué')
            ->call('validateDocument')->assertHasNoErrors();
        $this->assertSame('Autorisation modifiée depuis un champ imbriqué', $page->get($path));
    }

    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith([4])]
    public function test_free_content_blocks_and_optional_sublists_can_be_saved_in_a_rubric(int $rubricIndex): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get('data.'.$rubricsPath))[$rubricIndex];
        $content = [
            ['type' => 'heading', 'data' => ['text' => 'Titre entièrement libre']],
            ['type' => 'paragraph', 'data' => ['text' => 'Explication avant la liste']],
            ['type' => 'nested_list', 'data' => ['items' => [
                ['text' => 'Liste item 01', 'children' => []],
                ['text' => 'Liste item 02', 'children' => []],
                ['text' => 'Autre possibilité', 'show_bullet' => false, 'children' => [
                    ['text' => 'Sous-élément 01'], ['text' => 'Sous-élément 02'],
                ]],
            ]]],
            ['type' => 'paragraph', 'data' => ['text' => 'Conclusion après la liste']],
        ];

        $page->callAction(
            TestAction::make('edit')->schemaComponent($rubricsPath, 'form'),
            data: ['content' => $content], arguments: ['item' => $rubricKey],
        )->assertHasNoErrors()->call('validateDocument')->assertHasNoErrors();

        $saved = $page->get("data.$rubricsPath.$rubricKey.data");
        $html = view('filament.pages.partials.document-rubric-preview', $saved)->render();
        $this->assertStringContainsString('<strong>Titre entièrement libre</strong>', $html);
        $this->assertStringContainsString('Autre possibilité', $html);
        $this->assertStringContainsString('list-style: none', $html);
        $this->assertStringContainsString('<span>Sous-élément 01</span>', $html);
        $this->assertStringContainsString('<span>Sous-élément 02</span>', $html);
        $this->assertLessThan(strpos($html, 'Conclusion après la liste'), strpos($html, 'Explication avant la liste'));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_free_content_still_requires_text_for_titles_and_subitems(bool $subgroup): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "data.sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get($rubricsPath))[1];
        $contentPath = "$rubricsPath.$rubricKey.data.content";
        $contentKeys = array_keys($page->get($contentPath));
        $path = "$contentPath.$contentKeys[0].data.text";
        if ($subgroup) {
            $itemsPath = "$contentPath.$contentKeys[1].data.items";
            $itemKey = array_key_first($page->get($itemsPath));
            $childrenPath = "$itemsPath.$itemKey.children";
            $childKey = array_key_first($page->get($childrenPath));
            $path = "$childrenPath.$childKey.text";
        }

        $page->set($path, '')->call('validateDocument')
            ->assertHasErrors([$path => 'required'])->assertNotNotified();
    }

    public function test_duplicate_sections_are_rejected_on_the_server(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class)
            ->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => 'motor']);
        $key = array_key_last($page->get('data.sections'));

        $page->set("data.sections.$key.type", 'valve')->call('validateDocument')
            ->assertHasErrors(["data.sections.$key.type" => 'distinct'])->assertNotNotified();
    }

    /** Exerce le bouton du Repeater situé sous un élément de niveau 2. */
    public function test_a_third_level_can_be_added_dynamically_inside_the_first_list_item(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentKey = array_key_first($page->get("data.sections.$sectionKey.data.equipments"));
        $rubricsPath = "sections.$sectionKey.data.equipments.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get('data.'.$rubricsPath))[1];
        $contentPath = "$rubricsPath.$rubricKey.data.content";
        $contentKey = array_keys($page->get('data.'.$contentPath))[1];
        $itemsPath = "$contentPath.$contentKey.data.items";
        $itemKey = array_key_first($page->get('data.'.$itemsPath));
        $secondLevelPath = "$itemsPath.$itemKey.children";
        $secondKey = array_key_first($page->get('data.'.$secondLevelPath));
        $thirdLevelPath = "$secondLevelPath.$secondKey.children";

        $page->callAction(TestAction::make('add')->schemaComponent($thirdLevelPath, 'form'))->assertHasNoErrors();
        $newKey = array_key_last($page->get('data.'.$thirdLevelPath));
        $page->set("data.$thirdLevelPath.$newKey.text", 'Nouvelle possibilité au troisième niveau')
            ->call('validateDocument')->assertHasNoErrors();
        $this->assertCount(3, $page->get('data.'.$thirdLevelPath));
        $data = $page->get("data.$rubricsPath.$rubricKey.data");
        $html = view('filament.pages.partials.document-rubric-preview', $data)->render();
        $this->assertStringContainsString('<span>Nouvelle possibilité au troisième niveau</span>', $html);
        $this->assertStringContainsString('<span>Mode automatique actif</span>', $html);
        $this->assertStringContainsString('<span>OR</span>', $html);
    }

    /** Exerce les actions à l’intérieur de la vraie modale de rubrique. */
    public function test_deleted_modal_blocks_are_kept_and_replacements_are_inserted_immediately_below(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $rubricsPath = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_keys($page->get('data.'.$rubricsPath))[1];
        $page->mountAction(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric]);
        $path = 'mountedActions.0.data.content';
        $before = $page->get($path);
        $oldKey = array_key_first($before);

        $page->callAction(TestAction::make('delete')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['item' => $oldKey])
            ->assertHasNoErrors();
        $this->assertSame('deleted', $page->get("$path.$oldKey.data._revision"));
        $this->assertSame('Marcha (AND)', $page->get("$path.$oldKey.data.text"));
        $page->assertFormFieldReadOnly("content.$oldKey.data.text", 'mountedActionSchema0');

        $page->callAction(TestAction::make('add')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['block' => 'paragraph'])
            ->assertHasNoErrors();
        $after = $page->get($path);
        $newKey = array_values(array_diff(array_keys($after), array_keys($before)))[0];
        $this->assertSame([$oldKey, $newKey, ...array_slice(array_keys($before), 1)], array_keys($after));
        $this->assertSame('added', $after[$newKey]['data']['_revision']);
        $page->set("$path.$newKey.data.text", 'Nouveau texte après le bloc supprimé')
            ->callMountedAction()->assertHasNoErrors()
            ->call('validateDocument')->assertHasNoErrors();

        $saved = $page->get("data.$rubricsPath.$rubric.data");
        $html = view('filament.pages.partials.document-rubric-preview', $saved)->render();
        $this->assertStringContainsString('data-content-revision="deleted" style="color: #dc2626; text-decoration: line-through"', $html);
        $this->assertStringContainsString('data-content-revision="added" style="color: #dc2626"', $html);
        $this->assertLessThan(strpos($html, 'Nouveau texte après le bloc supprimé'), strpos($html, 'Marcha (AND)'));
    }

    public function test_deleted_list_lines_are_kept_and_new_lines_follow_them_in_the_modal(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $rubricsPath = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_keys($page->get('data.'.$rubricsPath))[1];
        $page->mountAction(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric]);
        $contentKey = array_keys($page->get('mountedActions.0.data.content'))[1];
        $componentPath = "content.$contentKey.data.items";
        $path = 'mountedActions.0.data.'.$componentPath;
        $before = $page->get($path);
        $oldKey = array_key_first($before);
        $page->callAction(TestAction::make('delete')->schemaComponent($componentPath, 'mountedActionSchema0'), arguments: ['item' => $oldKey])
            ->callAction(TestAction::make('add')->schemaComponent($componentPath, 'mountedActionSchema0'))
            ->assertHasNoErrors();
        $after = $page->get($path);
        $newKey = array_values(array_diff(array_keys($after), array_keys($before)))[0];
        $this->assertSame([$oldKey, $newKey, ...array_slice(array_keys($before), 1)], array_keys($after));
        $this->assertSame('deleted', $after[$oldKey]['_revision']);
        $this->assertNotEmpty($after[$oldKey]['children']);
        $page->set("$path.$newKey.text", 'Nouvelle ligne de remplacement')->callMountedAction()->assertHasNoErrors()
            ->call('validateDocument')->assertHasNoErrors();
        $html = view('filament.pages.partials.document-rubric-preview', $page->get("data.$rubricsPath.$rubric.data"))->render();
        $this->assertStringContainsString('text-decoration: line-through', $html);
        $this->assertStringContainsString('<span>Nouvelle ligne de remplacement</span>', $html);
    }

    public function test_cancelling_a_new_block_keeps_the_insertion_position_and_deleted_blocks_can_be_restored(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($page->get('data.sections'));
        $equipment = array_key_first($page->get("data.sections.$section.data.equipments"));
        $rubricsPath = "sections.$section.data.equipments.$equipment.rubrics";
        $rubric = array_keys($page->get('data.'.$rubricsPath))[1];
        $page->mountAction(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: ['item' => $rubric]);
        $path = 'mountedActions.0.data.content';
        $oldKeys = array_keys($page->get($path));
        $page->callAction(TestAction::make('delete')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['item' => $oldKeys[0]])
            ->callAction(TestAction::make('add')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['block' => 'paragraph']);
        $addedKey = array_keys($page->get($path))[1];
        $page->callAction(TestAction::make('delete')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['item' => $addedKey])
            ->callAction(TestAction::make('add')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['block' => 'paragraph'])
            ->assertHasNoErrors();
        $newKeys = array_keys($page->get($path));
        $this->assertArrayNotHasKey($addedKey, $page->get($path));
        $this->assertSame($oldKeys[0], $newKeys[0]);
        $this->assertSame($oldKeys[1], $newKeys[2]);
        $page->callAction(TestAction::make('restoreContent')->schemaComponent('content', 'mountedActionSchema0'), arguments: ['item' => $oldKeys[0]])
            ->assertHasNoErrors();
        $this->assertSame('unchanged', $page->get("$path.$oldKeys[0].data._revision"));
    }

    /** Les actions natives sont exercées pour vérifier conservation et restauration. */
    public function test_deleting_an_existing_equipment_keeps_its_content_and_can_be_undone(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $componentPath = "sections.$sectionKey.data.equipments";
        $equipmentKey = array_key_first($page->get('data.'.$componentPath));
        $before = $page->get("data.$componentPath.$equipmentKey");

        $page->callAction(TestAction::make('delete')->schemaComponent($componentPath, 'form'), arguments: ['item' => $equipmentKey])
            ->assertHasNoErrors();
        $deleted = $page->get("data.$componentPath.$equipmentKey");
        $this->assertSame('deleted', $deleted['_revision']);
        $this->assertSame($before['tag'], $deleted['tag']);
        $this->assertSame($before['description'], $deleted['description']);
        $this->assertSame(['deleted'], array_values(array_unique(array_column(array_column(array_values($deleted['rubrics']), 'data'), '_revision'))));
        $page->assertActionHidden(TestAction::make('delete')->schemaComponent($componentPath, 'form'), arguments: ['item' => $equipmentKey]);

        $page->callAction(TestAction::make('restoreEquipment')->schemaComponent($componentPath, 'form'), arguments: ['item' => $equipmentKey])
            ->call('validateDocument')->assertHasNoErrors();
        $restored = $page->get("data.$componentPath.$equipmentKey");
        $this->assertSame('unchanged', $restored['_revision']);
        $this->assertSame($before['rubrics'][array_key_first($before['rubrics'])]['data']['content'], $restored['rubrics'][array_key_first($restored['rubrics'])]['data']['content']);
    }

    public function test_new_equipment_is_red_and_disappears_when_its_addition_is_cancelled(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $path = "sections.$sectionKey.data.equipments";
        $page->callAction(TestAction::make('add')->schemaComponent($path, 'form'));
        $key = array_key_last($page->get('data.'.$path));
        $this->assertSame('added', $page->get("data.$path.$key._revision"));
        $rubrics = $page->get("data.$path.$key.rubrics");
        $preview = view('filament.pages.partials.document-rubric-preview', array_values($rubrics)[0]['data'])->render();
        $this->assertStringContainsString('color: #dc2626', $preview);
        $this->assertStringNotContainsString('line-through', $preview);

        $page->callAction(TestAction::make('delete')->schemaComponent($path, 'form'), arguments: ['item' => $key])
            ->assertHasNoErrors();
        $this->assertCount(2, $page->get('data.'.$path));
        $this->assertArrayNotHasKey($key, $page->get('data.'.$path));
    }

    public function test_an_individually_deleted_rubric_stays_deleted_after_restoring_its_equipment(): void
    {
        $this->signIn();
        $page = Livewire::test(DocumentBuilderDemo::class);
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipmentPath = "sections.$sectionKey.data.equipments";
        $equipmentKey = array_key_first($page->get('data.'.$equipmentPath));
        $rubricsPath = "$equipmentPath.$equipmentKey.rubrics";
        $rubricKey = array_keys($page->get('data.'.$rubricsPath))[3];
        $arguments = ['item' => $rubricKey];

        $page->callAction(TestAction::make('deleteRubric')->schemaComponent($rubricsPath, 'form'), arguments: $arguments)
            ->assertHasNoErrors();
        $deleted = $page->get("data.$rubricsPath.$rubricKey.data");
        $html = view('filament.pages.partials.document-rubric-preview', $deleted)->render();
        $this->assertStringContainsString('color: #dc2626; text-decoration: line-through', $html);
        $this->assertStringContainsString('AH – 100 %', $html);
        $page->assertActionHidden(TestAction::make('edit')->schemaComponent($rubricsPath, 'form'), arguments: $arguments);

        $page->callAction(TestAction::make('delete')->schemaComponent($equipmentPath, 'form'), arguments: ['item' => $equipmentKey])
            ->callAction(TestAction::make('restoreEquipment')->schemaComponent($equipmentPath, 'form'), arguments: ['item' => $equipmentKey]);
        $this->assertSame('deleted', $page->get("data.$rubricsPath.$rubricKey.data._revision"));
        $this->assertSame('unchanged', $page->get("data.$equipmentPath.$equipmentKey._revision"));
        $page->callAction(TestAction::make('restoreRubric')->schemaComponent($rubricsPath, 'form'), arguments: $arguments)
            ->call('validateDocument')->assertHasNoErrors();
        $this->assertSame('unchanged', $page->get("data.$rubricsPath.$rubricKey.data._revision"));
    }

    /** L’aperçu doit traiter les contenus saisis comme du texte. */
    public function test_the_rubric_preview_escapes_user_content(): void
    {
        $html = view('filament.pages.partials.document-rubric-preview', [
            'content' => [['type' => 'paragraph', 'data' => ['text' => '<script>alert(1)</script>']]],
        ])->render();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }
}

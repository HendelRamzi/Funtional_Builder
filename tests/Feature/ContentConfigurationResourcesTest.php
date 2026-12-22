<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Domain\InitialRubricDefinitions;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\EquipmentResource;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\CreateEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\EditEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\ListEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\CreateRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\EditRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\ListRubrics;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\RubricResource;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContentConfigurationResourcesTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_section_scope_uses_radios_and_reveals_checkboxes_only_when_restricted(): void
    {
        $this->signIn();
        $page = Livewire::test(CreateRubric::class)
            ->assertFormFieldExists('section_scope', fn ($field): bool => $field instanceof Radio)
            ->assertFormFieldExists('sections', fn ($field): bool => $field instanceof CheckboxList)
            ->assertFormFieldHidden('sections');

        $page->fillForm(['section_scope' => 'restricted'])->assertFormFieldVisible('sections')
            ->fillForm(['sections' => ['valve', 'motor']])->assertFormSet(['sections' => ['valve', 'motor']]);
        $page->fillForm(['section_scope' => 'all'])->assertFormFieldHidden('sections');
    }

    public function test_one_group_exists_by_default_and_only_additional_groups_can_be_deleted(): void
    {
        $this->signIn();
        $page = Livewire::test(CreateRubric::class);
        $keys = array_keys($page->get('data.definition.groups'));
        $this->assertCount(1, $keys);
        $delete = TestAction::make('delete')->schemaComponent('definition.groups', 'form');
        $page->assertActionHidden($delete, arguments: ['item' => $keys[0]])
            ->callAction(TestAction::make('add')->schemaComponent('definition.groups', 'form'), arguments: ['block' => 'group']);
        $this->assertCount(2, $page->get('data.definition.groups'));
        $page->assertActionVisible($delete, arguments: ['item' => $keys[0]])
            ->callAction($delete, arguments: ['item' => $keys[0]]);
        $keys = array_keys($page->get('data.definition.groups'));
        $this->assertCount(1, $keys);
        $page->assertActionHidden($delete, arguments: ['item' => $keys[0]]);

        // Une requête qui contourne l'interface ne peut pas enregistrer une rubrique vide.
        $page->fillForm(['label' => 'Rubrique vide', 'definition' => ['groups' => []]])
            ->call('create')->assertHasFormErrors(['definition.groups']);
        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_group_keys_are_generated_automatically_and_preserved_on_edit(): void
    {
        $this->signIn();
        $page = Livewire::test(CreateRubric::class)->assertDontSee('Clé du groupe')
            ->fillForm(['label' => 'Rubrique', 'section_scope' => 'all']);
        // Utilise l'action réelle d'ajout afin de vérifier les valeurs générées par Filament.
        for ($index = 0; $index < 2; $index++) {
            if ($index > 0) {
                $page->callAction(TestAction::make('add')->schemaComponent('definition.groups', 'form'), arguments: ['block' => 'group']);
            }
            $key = array_key_last($page->get('data.definition.groups'));
            $page->set("data.definition.groups.$key.data.block_type", 'paragraph');
        }
        $page->call('create')->assertHasNoFormErrors();

        $rubric = Rubric::firstOrFail();
        $keys = array_column($rubric->definition['groups'], 'key');
        $this->assertCount(2, array_unique($keys));
        $this->assertMatchesRegularExpression('/^group_[a-f0-9]+$/', $keys[0]);
        Livewire::test(EditRubric::class, ['record' => $rubric->id])
            ->assertDontSee('Clé du groupe')->fillForm(['label' => 'Titre modifié'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($keys, array_column($rubric->fresh()->definition['groups'], 'key'));
    }

    public function test_group_format_uses_a_single_select_when_editing_existing_definitions(): void
    {
        $this->signIn();
        $rubric = Rubric::factory()->create();
        $page = Livewire::test(EditRubric::class, ['record' => $rubric->id]);
        $key = array_key_first($page->get('data.definition.groups'));

        $page->assertFormFieldExists("definition.groups.$key.data.block_type", fn (Select $field): bool => ! $field->isMultiple())
            ->assertDontSee('Informations de la rubrique')->assertSee('Titre de la rubrique')->assertSee('Structure et contenu');
        $this->assertSame('paragraph', $page->get("data.definition.groups.$key.data.block_type"));
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(['paragraph'], $rubric->fresh()->definition['groups'][0]['allowed_blocks']);
    }

    #[TestWith(['/admin/rubrics'])]
    #[TestWith(['/admin/rubrics/create'])]
    #[TestWith(['/admin/equipment-types'])]
    #[TestWith(['/admin/equipment-types/create'])]
    public function test_configuration_pages_require_authentication(string $url): void
    {
        $this->get($url)->assertRedirect('/admin/login');
    }

    public function test_resources_are_registered_in_the_admin_panel(): void
    {
        // Le modèle User actuel autorise le panel uniquement en environnement local.
        config(['app.env' => 'local']);
        $this->signIn();

        $this->assertContains(RubricResource::class, Filament::getCurrentPanel()->getResources());
        $this->assertContains(EquipmentResource::class, Filament::getCurrentPanel()->getResources());
        $this->get(RubricResource::getUrl('create'))->assertOk();
        $this->get(EquipmentResource::getUrl('create'))->assertOk();
    }

    public function test_an_admin_can_create_a_restricted_rubric_with_ordered_groups(): void
    {
        $this->signIn();
        $data = $this->rubricData();
        $data['section_scope'] = 'restricted';
        $data['sections'] = ['motor'];
        $data['definition']['groups'][] = ['type' => 'group', 'data' => [
            'key' => 'paro', 'label' => 'Paro (OR)', 'block_type' => 'nested_list',
            'required' => true, 'max_depth' => 3, 'max_text_length' => 500,
        ]];

        Livewire::test(CreateRubric::class)->fillForm($data)->call('create')->assertHasNoFormErrors();

        $rubric = Rubric::where('label', 'Rubrique de test')->firstOrFail();
        $this->assertSame(['body', 'paro'], array_column($rubric->definition['groups'], 'key'));
        $this->assertSame(3, $rubric->definition['groups'][1]['max_depth']);
        $this->assertSame(['motor'], $rubric->sections->pluck('section_code')->all());
        $this->assertDatabaseCount('rubrics', 1);
    }

    public function test_editing_a_rubric_rehydrates_its_builder_and_preserves_its_groups(): void
    {
        $this->signIn();
        $definition = app(InitialRubricDefinitions::class)->all()[0];
        $rubric = app(SaveRubric::class)->handle($definition);

        Livewire::test(EditRubric::class, ['record' => $rubric->id])
            ->assertFormSet(['sections' => ['motor']])
            ->fillForm(['label' => 'Conditions du moteur'])->call('save')->assertHasNoFormErrors();

        $stored = $rubric->fresh();
        $this->assertSame('Conditions du moteur', $stored->label);
        $this->assertSame(['marcha', 'paro'], array_column($stored->definition['groups'], 'key'));
        $this->assertSame(['Marcha (AND)', 'Paro (OR)'], array_column($stored->definition['groups'], 'label'));
    }

    public function test_empty_rubric_forms_show_required_errors_without_writing_records(): void
    {
        $this->signIn();

        Livewire::test(CreateRubric::class)->call('create')
            ->assertHasFormErrors(['label' => 'required']);

        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_duplicate_group_keys_are_rejected_in_the_builder(): void
    {
        $this->signIn();
        $data = $this->rubricData();
        $data['definition']['groups'][] = $data['definition']['groups'][0];

        Livewire::test(CreateRubric::class)->fillForm($data)->call('create')
            ->assertHasFormErrors(['definition.groups']);

        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_rubrics_can_be_created_without_a_code_and_without_a_group_title(): void
    {
        $this->signIn();
        $data = $this->rubricData();
        $data['definition']['groups'][0]['data']['label'] = null;

        Livewire::test(CreateRubric::class)->assertFormFieldDoesNotExist('code')
            ->fillForm($data)->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseCount('rubrics', 1);
        $rubric = Rubric::firstOrFail();
        $this->assertNull($rubric->definition['groups'][0]['label']);
        $this->assertArrayNotHasKey('code', $rubric->getAttributes());
    }

    public function test_equipment_creation_persists_the_selected_rubric_order(): void
    {
        $this->signIn();
        $rubrics = Rubric::factory()->count(2)->create();

        Livewire::test(CreateEquipment::class)->assertFormSet(['allows_equipment_text' => true])->fillForm([
            'code' => 'ValvAn', 'label' => 'Vanne analogique', 'section_code' => 'valve',
            'rubric_selection' => [$rubrics[1]->id, $rubrics[0]->id],
        ])->call('create')->assertHasNoFormErrors();

        $equipment = Equipment::where('code', 'ValvAn')->firstOrFail();
        $this->assertSame('valve', $equipment->section_code);
        $this->assertTrue($equipment->allows_equipment_text);
        $this->assertSame([$rubrics[1]->id, $rubrics[0]->id], $equipment->rubrics->modelKeys());
    }

    public function test_equipment_editing_reloads_and_updates_the_existing_selection(): void
    {
        $this->signIn();
        $equipment = Equipment::factory()->create(['allows_equipment_text' => true]);
        $rubrics = Rubric::factory()->count(3)->create();
        $selected = [$rubrics[1]->id, $rubrics[0]->id];
        app(SyncEquipmentRubrics::class)->handle($equipment, $selected);

        Livewire::test(EditEquipment::class, ['record' => $equipment->id])
            ->assertFormSet(['rubric_selection' => $selected, 'allows_equipment_text' => true])
            ->fillForm(['rubric_selection' => [$rubrics[1]->id, $rubrics[2]->id], 'allows_equipment_text' => false])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame([$rubrics[1]->id, $rubrics[2]->id], $equipment->fresh()->rubrics->modelKeys());
        $this->assertFalse($equipment->fresh()->allows_equipment_text);
    }

    public function test_rubric_options_are_filtered_by_the_selected_section(): void
    {
        $this->signIn();
        $motorOnly = app(SaveRubric::class)->handle(app(InitialRubricDefinitions::class)->all()[0]);
        $common = Rubric::factory()->create();
        $page = Livewire::test(CreateEquipment::class)
            ->fillForm(['section_code' => 'motor', 'rubric_selection' => [$motorOnly->id, $common->id]])
            ->set('data.section_code', 'valve')
            ->assertFormSet(['rubric_selection' => [$common->id]]);

        $page->assertFormFieldExists('rubric_selection', function (CheckboxList $field) use ($motorOnly, $common): bool {
            $options = $field->getOptions();

            return $field->getColumns('md') === 3 && isset($options[$common->id]) && ! isset($options[$motorOnly->id]);
        });
    }

    public function test_incompatible_equipment_creation_is_rejected_even_by_the_server_action(): void
    {
        $motorOnly = app(SaveRubric::class)->handle(app(InitialRubricDefinitions::class)->all()[0]);
        try {
            app(SaveEquipment::class)->handle([
                'code' => 'ValvAn', 'label' => 'Vanne analogique', 'section_code' => 'valve',
                'rubric_selection' => [['rubric_id' => $motorOnly->id]],
            ]);
            $this->fail('Association incompatible acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rubrics', $exception->errors());
        }
        $this->assertDatabaseCount('equipments', 0);
        $this->assertDatabaseCount('equipment_rubric', 0);
    }

    public function test_restricting_a_used_rubric_shows_the_error_in_the_form(): void
    {
        $this->signIn();
        $rubric = Rubric::factory()->create();
        $equipment = Equipment::factory()->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);

        Livewire::test(EditRubric::class, ['record' => $rubric->id])->fillForm([
            'section_scope' => 'restricted', 'sections' => ['motor'],
        ])->call('save')->assertHasFormErrors(['sections']);

        $this->assertDatabaseHas('rubrics', ['id' => $rubric->id, 'section_scope' => 'all']);
    }

    public function test_invalid_depth_is_displayed_on_the_builder_field(): void
    {
        $this->signIn();
        $data = $this->rubricData();
        $data['definition']['groups'][0]['data']['block_type'] = 'nested_list';
        $data['definition']['groups'][0]['data']['max_depth'] = 7;
        $page = Livewire::test(CreateRubric::class)->fillForm($data);
        $key = array_key_first($page->get('data.definition.groups'));

        $page->call('create')->assertHasFormErrors(["definition.groups.$key.data.max_depth" => 'max']);

        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_restricted_rubrics_require_a_section_in_the_form(): void
    {
        $this->signIn();
        $data = $this->rubricData();
        $data['section_scope'] = 'restricted';
        $data['sections'] = [];

        Livewire::test(CreateRubric::class)->fillForm($data)->call('create')->assertHasFormErrors(['sections' => 'required']);

        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_duplicate_equipment_codes_are_displayed_as_form_errors(): void
    {
        $this->signIn();
        Equipment::factory()->create(['code' => 'ValvAn']);

        Livewire::test(CreateEquipment::class)->fillForm([
            'code' => 'ValvAn', 'label' => 'Vanne analogique', 'section_code' => 'valve', 'rubric_selection' => [],
        ])->call('create')->assertHasFormErrors(['code' => 'unique']);

        $this->assertDatabaseCount('equipments', 1);
    }

    public function test_failed_section_changes_restore_the_previous_equipment_and_selection(): void
    {
        $rubric = app(SaveRubric::class)->handle(app(InitialRubricDefinitions::class)->all()[0]);
        $equipment = Equipment::factory()->forSection('motor')->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        try {
            app(SaveEquipment::class)->handle([
                'code' => $equipment->code, 'label' => 'Modification refusée', 'section_code' => 'valve',
                'rubric_selection' => [['rubric_id' => $rubric->id]],
            ], $equipment);
            $this->fail('Sélection incompatible acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rubrics', $exception->errors());
        }
        $this->assertSame($equipment->label, $equipment->fresh()->label);
        $this->assertSame('motor', $equipment->fresh()->section_code);
        $this->assertSame([$rubric->id], $equipment->fresh()->rubrics->modelKeys());
    }

    public function test_list_pages_support_search_and_section_filters(): void
    {
        $this->signIn();
        $valve = Equipment::factory()->create(['code' => 'ValvAn']);
        $motor = Equipment::factory()->forSection('motor')->create(['code' => 'MotElec']);
        $rubric = Rubric::factory()->create(['label' => 'Control']);

        Livewire::test(ListEquipment::class)->assertCanSeeTableRecords([$valve, $motor])
            ->filterTable('section_code', 'motor')->assertCanSeeTableRecords([$motor])->assertCanNotSeeTableRecords([$valve]);
        Livewire::test(ListRubrics::class)->searchTable('Control')->assertCanSeeTableRecords([$rubric]);
    }

    /** Les tests utilisent le même accès authentifié que les ressources existantes. */
    private function signIn(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    /** @return array<string, mixed> */
    private function rubricData(): array
    {
        return [
            'label' => 'Rubrique de test', 'section_scope' => 'all',
            'definition' => ['groups' => [['type' => 'group', 'data' => [
                'key' => 'body', 'label' => 'Contenu', 'block_type' => 'paragraph',
                'required' => true, 'max_depth' => 2, 'max_text_length' => 2000,
            ]]]],
        ];
    }
}

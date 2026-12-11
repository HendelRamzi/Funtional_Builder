<?php

namespace Tests\Feature;

use App\Filament\Pages\DocumentBuilderDemo;
use App\Filament\Pages\RubricCatalogueOrder;
use App\Filament\Pages\Settings;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RubricCatalogueOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_engineer_saves_a_last_to_first_move_and_the_builder_uses_the_same_picker_order(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $engineer = User::factory()->engineer()->create();
        $admin = User::factory()->superAdmin()->create();
        $alarm = Rubric::factory()->create(['label' => 'Alarmes']);
        $startStop = Rubric::factory()->create(['label' => 'Condiciones paro-marcha']);
        $interlock = Rubric::factory()->create(['label' => 'Enclavamiento']);
        app(SaveEquipment::class)->handle([
            'code' => 'VALVE_DEMO', 'label' => 'Valve test', 'family_code' => 'valve',
            'rubric_selection' => [
                ['rubric_id' => $alarm->id], ['rubric_id' => $startStop->id], ['rubric_id' => $interlock->id],
            ],
        ]);
        $order = [$interlock->id, $alarm->id, $startStop->id];

        $this->actingAs($engineer);
        Livewire::test(Settings::class)->assertSee(RubricCatalogueOrder::getUrl(), false);
        Livewire::test(RubricCatalogueOrder::class)
            ->assertCanSeeTableRecords([$alarm, $startStop, $interlock], inOrder: true)
            ->call('reorderTable', array_map(strval(...), $order), (string) $interlock->id)
            ->assertNotified('Ordre des rubriques enregistré');

        $this->actingAs($admin);
        Livewire::test(RubricCatalogueOrder::class)
            ->assertCanSeeTableRecords([$interlock, $alarm, $startStop], inOrder: true);
        $builder = Livewire::test(DocumentBuilderDemo::class);
        $section = array_key_first($builder->get('data.sections'));
        $equipment = array_key_first($builder->get("data.sections.$section.data.equipments"));
        $path = "sections.$section.data.equipments.$equipment.rubrics";
        $builder->set('data.'.$path, []);
        $picker = $builder->instance()->getSchemaComponent('form.'.$path);
        $this->assertSame(
            array_map(fn (int $id): string => 'rubric_'.$id, $order),
            array_values(array_map(fn ($block): string => $block->getName(), $picker->getBlockPickerBlocks())),
        );

        $newRubric = app(SaveRubric::class)->handle(Rubric::factory()->make(['label' => 'Autres conditions'])->toArray());
        $this->assertSame([...$order, $newRubric->id], Rubric::query()->inCatalogueOrder()->pluck('id')->all());
    }

    public function test_stale_reorder_reloads_the_saved_order_after_a_new_rubric_is_created(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        [$alarm, $interlock] = Rubric::factory()->count(2)->create();
        $page = Livewire::test(RubricCatalogueOrder::class);
        $newRubric = Rubric::factory()->create();

        $page->call('reorderTable', [$interlock->id, $alarm->id])
            ->assertNotified('Le catalogue a changé')
            ->assertCanSeeTableRecords([$alarm, $interlock, $newRubric], inOrder: true)
            ->assertSet('catalogueIds', array_map(strval(...), [$alarm->id, $interlock->id, $newRubric->id]));
    }

    public function test_the_settings_button_is_disabled_when_the_catalogue_is_empty(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());

        Livewire::test(Settings::class)
            ->assertSee('Ordonner les rubriques')
            ->assertSee('disabled', false)
            ->assertDontSee(RubricCatalogueOrder::getUrl(), false);
    }

    public function test_a_user_without_the_permission_cannot_open_the_reorder_page(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->projectManager()->create());

        $this->get(RubricCatalogueOrder::getUrl())->assertForbidden();
    }
}

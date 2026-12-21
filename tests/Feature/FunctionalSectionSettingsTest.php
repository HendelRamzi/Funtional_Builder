<?php

namespace Tests\Feature;

use App\Filament\Pages\FunctionalSectionOrder;
use App\Filament\Pages\FunctionalSectionSettings;
use App\Filament\Pages\FunctionalSettings;
use App\Filament\Pages\Settings;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\FunctionalDocuments\Application\PreviewFunctionalWordImport;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages\ComposeFunctionalDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FunctionalSectionSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_engineers_can_manage_the_shared_section_catalogue(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());
        Livewire::test(Settings::class)->assertSee(FunctionalSettings::getUrl(), false);
        $settings = Livewire::test(FunctionalSettings::class)
            ->assertSee('Ordonner les sections')
            ->assertSee(FunctionalSectionOrder::getUrl(), false)
            ->assertSee('Modifier les sections')
            ->assertSee(FunctionalSectionSettings::getUrl(), false);
        $this->assertSame(
            [Settings::getUrl(), FunctionalSettings::getUrl()],
            array_map(fn (NavigationItem $item): ?string => $item->getUrl(), $settings->instance()->getSubNavigation()),
        );
        $page = Livewire::test(FunctionalSectionSettings::class)
            ->assertActionHasUrl('back', FunctionalSettings::getUrl())
            ->assertSeeInOrder(['Valves', 'Moteurs', 'Controladores', 'Indicadores', 'Otros'])
            ->callTableAction('create', data: ['label' => 'Otros'])->assertHasFormErrors(['label' => 'unique']);

        $page->fillForm(['label' => ' Sécurité '])->callMountedTableAction()->assertHasNoErrors();
        $section = DocumentSectionType::query()->where('label', 'Sécurité')->firstOrFail();
        $code = $section->code;

        $page->callTableAction('edit', $section->getKey(), data: ['label' => 'Protecciones'])->assertHasNoErrors();
        $section->refresh();
        $this->assertSame('Protecciones', $section->label);
        $this->assertSame($code, $section->code);

        $page->callTableAction('delete', $section->getKey())->assertHasNoErrors()
            ->assertCanNotSeeTableRecords([$section]);
        $this->assertSoftDeleted($section);

        $this->actingAs(User::factory()->superAdmin()->create());
        Livewire::test(FunctionalSectionSettings::class)->filterTable('trashed', '0')
            ->callTableAction('restore', $section->getKey())->assertHasNoErrors();
        $this->assertNotSoftDeleted($section);
    }

    public function test_users_without_settings_permission_cannot_open_section_settings(): void
    {
        $this->actingAs(User::factory()->projectManager()->create());

        $this->get(FunctionalSettings::getUrl(panel: 'admin'))->assertForbidden();
        $this->get(FunctionalSectionSettings::getUrl(panel: 'admin'))->assertForbidden();
        $this->get(FunctionalSectionOrder::getUrl(panel: 'admin'))->assertForbidden();
    }

    public function test_shared_order_is_applied_to_the_form_and_rejects_stale_reorders(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->engineer()->create());
        $this->get(FunctionalSectionOrder::getUrl(panel: 'admin'))->assertOk();
        DocumentSectionType::where('code', 'indicator')->firstOrFail()->delete();
        $order = Livewire::test(FunctionalSectionOrder::class)
            ->assertSeeInOrder(['Valves', 'Moteurs', 'Controladores', 'Otros'])
            ->assertDontSee('Indicadores');
        $stale = Livewire::test(FunctionalSectionOrder::class);
        $ids = $order->get('catalogueIds');
        $newOrder = [array_pop($ids), ...$ids];
        $order->call('reorderTable', $newOrder)
            ->assertNotified('Ordre des sections enregistré')
            ->assertSeeInOrder(['Otros', 'Valves', 'Moteurs', 'Controladores']);
        $stale->call('reorderTable', [...$ids, $newOrder[0]])
            ->assertNotified('Le catalogue a changé')
            ->assertSeeInOrder(['Otros', 'Valves', 'Moteurs', 'Controladores']);

        $import = app(PreviewFunctionalWordImport::class)->review([
            ['heading' => 1, 'text' => 'Valves'],
            ['heading' => 1, 'text' => 'Otros'],
        ]);
        $this->assertSame(['otros', 'valve'], array_column($import['state']['sections'], 'type'));
        $this->assertSame([0 => 'section', 1 => 'section'], $import['sources']);

        $section = DocumentSectionType::factory()->create(['label' => 'Utilidades']);
        Livewire::test(FunctionalSectionSettings::class)
            ->assertSeeInOrder(['Otros', 'Valves', 'Moteurs', 'Controladores', 'Utilidades']);
        $order->call('reorderTable', $newOrder)
            ->assertNotified('Le catalogue a changé')
            ->assertSet('catalogueIds', [...$newOrder, (string) $section->id]);

        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $document = FunctionalDocument::factory()->create();
        app(RevisionWorkflow::class)->start($document, $admin);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id]);
        $add = TestAction::make('add')->schemaComponent('sections', 'form');
        foreach ([$section->code, 'valve', 'otros'] as $code) {
            $page->callAction($add, arguments: ['block' => $code])->assertHasNoErrors();
        }
        $this->assertSame(['otros', 'valve', $section->code], array_column($page->get('data.sections'), 'type'));
        $page->call('saveDocument')->assertHasNoErrors();

        $reopened = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id]);
        $this->assertSame(['otros', 'valve', $section->code], array_column($reopened->get('data.sections'), 'type'));
    }

    public function test_a_valve_is_only_selectable_and_accepted_in_its_own_section(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $valve = app(SaveEquipment::class)->handle([
            'code' => 'VANNE', 'label' => 'Vanne de sécurité', 'section_code' => 'valve', 'rubric_selection' => [],
        ]);
        $this->assertSame('Valves', $valve->section->label);
        $this->assertTrue($valve->section->equipments()->whereKey($valve->getKey())->exists());

        $document = FunctionalDocument::factory()->create();
        $draft = app(RevisionWorkflow::class)->start($document, $admin);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id]);
        $addSection = TestAction::make('add')->schemaComponent('sections', 'form');
        $page->callAction($addSection, arguments: ['block' => 'otros']);
        $sectionKey = array_key_first($page->get('data.sections'));
        $addEquipment = TestAction::make('add')->schemaComponent("sections.$sectionKey.data.equipments", 'form');
        $page->callAction($addEquipment, data: ['equipment_type_id' => $valve->id])->assertHasActionErrors(['equipment_type_id']);

        $state = $page->get('data');
        $state['sections'][$sectionKey]['data']['equipments'] = [[
            '_tracking_id' => (string) Str::uuid(), 'equipment_type_id' => $valve->id,
        ]];
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Type incompatible avec la section.');
        app(RevisionContent::class)->fromForm($draft, $state, [], $admin);
    }

    public function test_a_legacy_equipment_in_another_section_can_still_be_opened_and_saved(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin = User::factory()->superAdmin()->create());
        $valve = app(SaveEquipment::class)->handle([
            'code' => 'VANNE', 'label' => 'Vanne de sécurité', 'section_code' => 'valve', 'rubric_selection' => [],
        ]);
        $document = FunctionalDocument::factory()->create();
        $draft = app(RevisionWorkflow::class)->start($document, $admin);
        $store = app(RevisionStore::class);
        $store->write($draft, ['sections' => [[
            'id' => (string) Str::uuid(), 'family' => 'otros', 'label' => 'Otros',
            'equipments' => [[
                'id' => (string) Str::uuid(), 'source_key' => (string) $valve->id, 'tag' => 'XV-101', 'description' => 'Vanne historique',
                'type' => ['id' => $valve->id, 'family' => 'valve', 'code' => $valve->code, 'label' => $valve->label, 'rubrics' => []],
                'rubrics' => [],
            ]],
        ]]], $admin, false);

        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('XV-101')
            ->call('saveDocument')->assertHasNoErrors();

        $section = $store->read($draft->fresh())->sections[0];
        $this->assertSame('otros', $section['family']);
        $this->assertSame('XV-101', $section['equipments'][0]['tag']);
    }

    public function test_custom_section_keeps_its_equipment_and_displays_the_latest_label_in_old_revisions(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $section = DocumentSectionType::factory()->create(['label' => 'Utilidades']);
        $document = FunctionalDocument::factory()->create();
        $workflow = app(RevisionWorkflow::class);
        $revision = $workflow->start($document, $admin);
        $page = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('Otros')
            ->assertSee('Utilidades')
            ->callAction(TestAction::make('add')->schemaComponent('sections', 'form'), arguments: ['block' => $section->code])
            ->assertHasNoErrors();
        $sectionKey = array_key_first($page->get('data.sections'));
        $equipments = "sections.$sectionKey.data.equipments";

        foreach (['Pompe', 'Capteur'] as $label) {
            $type = app(SaveEquipment::class)->handle([
                'code' => $label, 'label' => $label, 'section_code' => $section->code, 'rubric_selection' => [],
            ]);
            $page->callAction(TestAction::make('add')->schemaComponent($equipments, 'form'), data: ['equipment_type_id' => $type->id])
                ->assertHasNoErrors();
            $key = array_key_last($page->get('data.'.$equipments));
            $page->set("data.$equipments.$key.tag", $label.'-01');
        }

        $page->call('saveDocument')->assertHasNoErrors();
        $content = app(RevisionContent::class);
        $savedSection = $content->read($revision->fresh())->sections[0];
        $this->assertSame(['Capteur-01', 'Pompe-01'], array_column($savedSection['equipments'], 'tag'));
        $workflow->publish($revision, $admin, publicationComment: 'Révision validée.');

        $section->update(['label' => 'Servicios']);
        $draft = $workflow->start($document, $admin);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('Servicios')
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertSame('Servicios', $content->read($draft->fresh())->sections[0]['label']);

        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id, 'revision' => $revision->id])
            ->assertSee('Servicios')->assertDontSee('Utilidades')->assertSee('Pompe-01');
        $this->assertSame('Utilidades', $content->read($revision->fresh())->sections[0]['label']);

        $section->delete();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id, 'revision' => $revision->id])
            ->assertSee('Servicios')->assertSee('Pompe-01');
        $draftPage = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('Servicios')->assertSee('Capteur-01')
            ->assertFormFieldExists('sections', fn (Builder $builder): bool => ! collect($builder->getBlockPickerBlocks())
                ->contains(fn (Block $block): bool => $block->getName() === $section->code))
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertSame($savedSection['equipments'], $content->read($draft->fresh())->sections[0]['equipments']);

        $staleForm = $draftPage->get('data');
        $staleForm['sections'] = [['type' => $section->code, 'data' => ['_tracking_id' => (string) Str::uuid()]]];

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Cette section est inconnue ou a été retirée du catalogue.');
        $content->fromForm($draft->fresh(), $staleForm, [], $admin);
    }
}

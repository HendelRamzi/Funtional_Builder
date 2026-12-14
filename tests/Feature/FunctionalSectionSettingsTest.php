<?php

namespace Tests\Feature;

use App\Filament\Pages\FunctionalSectionSettings;
use App\Filament\Pages\FunctionalSettings;
use App\Filament\Pages\Settings;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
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
    }

    public function test_custom_section_keeps_mixed_equipment_and_its_published_label_after_catalogue_changes(): void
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

        foreach (['motor', 'valve'] as $family) {
            $type = app(SaveEquipment::class)->handle([
                'code' => $family, 'label' => $family, 'family_code' => $family, 'rubric_selection' => [],
            ]);
            $page->callAction(TestAction::make('add')->schemaComponent($equipments, 'form'), data: ['equipment_type_id' => $type->id])
                ->assertHasNoErrors();
            $key = array_key_last($page->get('data.'.$equipments));
            $page->set("data.$equipments.$key.tag", $family.'-01');
        }

        $page->call('saveDocument')->assertHasNoErrors();
        $content = app(RevisionContent::class);
        $savedSection = $content->read($revision->fresh())->sections[0];
        $this->assertSame(['motor-01', 'valve-01'], array_column($savedSection['equipments'], 'tag'));
        $workflow->publish($revision, $admin, publicationComment: 'Révision validée.');

        $section->update(['label' => 'Servicios']);
        $draft = $workflow->start($document, $admin);
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('Servicios')
            ->call('saveDocument')->assertHasNoErrors();
        $this->assertSame('Servicios', $content->read($draft->fresh())->sections[0]['label']);

        $section->delete();
        Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id, 'revision' => $revision->id])
            ->assertSee('Utilidades')->assertDontSee('Servicios')->assertSee('motor-01');
        $draftPage = Livewire::test(ComposeFunctionalDocument::class, ['record' => $document->id])
            ->assertSee('Servicios')->assertSee('valve-01')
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

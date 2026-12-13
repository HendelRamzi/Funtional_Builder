<?php

namespace Tests\Feature;

use App\Filament\Support\PrototypeRevisions;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\CreateRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\EditRubric;
use App\Modules\ContentConfiguration\Presentation\Livewire\RubricForm;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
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
            'label' => 'Condiciones marcha-paro', 'family_scope' => 'all', 'definition' => ['groups' => $groups],
        ])->call('create')->assertHasNoFormErrors();
        $rubric = Rubric::firstOrFail();
        $this->assertFalse($rubric->definition['groups'][1]['required']);
        $page = Livewire::test(EditRubric::class, ['record' => $rubric->id]);
        $keys = array_keys($page->get('data.definition.groups'));
        $page->set('data.definition.groups.'.$keys[1].'.data.required', true)->call('save')->assertHasNoFormErrors();
        $this->assertTrue($rubric->fresh()->definition['groups'][1]['required']);
    }

    /** @return array{DocumentRevision, User, array<string, mixed>} */
    private function documentExample(bool $required): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $actor = User::factory()->superAdmin()->create();
        $this->actingAs($actor);
        $definition = $this->definition('nested_list', $required);
        $rubric = Rubric::factory()->create(['label' => $definition['label'], 'definition' => ['groups' => $definition['groups']]]);
        $equipment = Equipment::factory()->forFamily(EquipmentFamily::Motor)->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        $revision = DocumentRevision::factory()->create();
        $state = ['sections' => [['type' => 'motor', 'data' => ['equipments' => [[
            'equipment_type_id' => $equipment->id, 'tag' => 'M-101', 'description' => 'Moteur',
            'rubrics' => [['type' => 'rubric_'.$rubric->id, 'data' => ['rubric_id' => $rubric->id, 'content' => $this->content('nested_list')]]],
        ]]]]]];

        return [$revision, $actor, PrototypeRevisions::identify($state)];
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
            ->call('callMountedAction')->assertHasNoErrors()->assertSee('Paro (OR)')->assertSee('Arrêt demandé');
    }
}

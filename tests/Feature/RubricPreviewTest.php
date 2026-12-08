<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Domain\InitialRubricDefinitions;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\CreateRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\EditRubric;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RubricPreviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_creation_preview_updates_the_title_format_and_nested_depth_without_saving(): void
    {
        $this->signIn();
        $page = Livewire::test(CreateRubric::class)->assertSee('Choisissez un format pour afficher son aperçu.')
            ->fillForm(['label' => 'Enclavamientos', 'definition' => ['groups' => [$this->group(null, 'nested_list')]]]);
        $key = array_key_first($page->get('data.definition.groups'));

        $page->assertSee('Première condition')->assertSee('Condition de niveau 2');
        $page->set("data.definition.groups.$key.data.max_depth", 3)->assertSee('Condition de niveau 3');
        $page->set('data.label', 'Enclavamientos de sécurité');
        $this->assertStringContainsString('Enclavamientos de sécurité', $this->preview($page->html()));
        $page->set("data.definition.groups.$key.data.block_type", 'paragraph');
        $this->assertStringContainsString('Exemple de texte', $this->preview($page->html()));
        $this->assertStringNotContainsString('Première condition', $this->preview($page->html()));
        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_builder_addition_deletion_and_reordering_refresh_the_preview(): void
    {
        $this->signIn();
        $page = Livewire::test(CreateRubric::class);
        $keys = array_keys($page->get('data.definition.groups'));
        $this->assertCount(1, $keys);
        $page->set("data.definition.groups.{$keys[0]}.data.label", 'Marcha (AND)')
            ->set("data.definition.groups.{$keys[0]}.data.block_type", 'nested_list')
            ->callAction(TestAction::make('add')->schemaComponent('definition.groups', 'form'), arguments: ['block' => 'group']);
        $keys = array_keys($page->get('data.definition.groups'));
        $page->set("data.definition.groups.{$keys[1]}.data.label", 'Paro (OR)')
            ->set("data.definition.groups.{$keys[1]}.data.block_type", 'nested_list');
        $this->assertStringContainsString('Marcha (AND)', $this->preview($page->html()));
        $page->callAction(TestAction::make('reorder')->schemaComponent('definition.groups', 'form'), arguments: ['items' => array_reverse($keys)]);
        $preview = $this->preview($page->html());
        $this->assertLessThan(strpos($preview, 'Marcha (AND)'), strpos($preview, 'Paro (OR)'));
        $page->callAction(TestAction::make('delete')->schemaComponent('definition.groups', 'form'), arguments: ['item' => $keys[0]]);
        $this->assertStringNotContainsString('Marcha (AND)', $this->preview($page->html()));
        $this->assertDatabaseCount('rubrics', 0);
    }

    #[TestWith([2, 'Enclavamientos', null])]
    #[TestWith([3, 'Control', null])]
    #[TestWith([0, 'Condiciones marcha-paro', 'Marcha (AND)'])]
    public function test_edit_preview_uses_existing_titles_without_duplicating_the_rubric_title(int $index, string $title, ?string $subtitle): void
    {
        $this->signIn();
        $rubric = app(SaveRubric::class)->handle(app(InitialRubricDefinitions::class)->all()[$index]);
        $page = Livewire::test(EditRubric::class, ['record' => $rubric->id])->assertFormFieldDoesNotExist('code');
        $preview = $this->preview($page->html());

        $this->assertSame(1, substr_count($preview, $title));
        if ($subtitle) {
            $this->assertStringContainsString($subtitle, $preview);
        } else {
            $this->assertStringNotContainsString('<h3', $preview);
        }
        $page->fillForm(['label' => 'Titre modifié']);
        $this->assertStringContainsString('Titre modifié', $this->preview($page->html()));
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame('Titre modifié', $rubric->fresh()->label);
        $this->assertSame($rubric->id, $rubric->fresh()->compiledDefinition()->id);
    }

    #[TestWith(['paragraph', 'Exemple de texte'])]
    #[TestWith(['bullet_list', 'Premier élément'])]
    #[TestWith(['numbered_list', 'Premier élément'])]
    #[TestWith(['nested_list', 'Condition de niveau 2'])]
    #[TestWith(['alarms', 'AH – 5 bar, activada despues de 20 s.'])]
    #[TestWith(['parameters', 'P01 - 50 % - Apertura de referencia'])]
    #[TestWith(['timers', 'T01 - 5 s - Tiempo de apertura'])]
    public function test_each_available_format_has_a_document_preview(string $format, string $example): void
    {
        $html = view('content-configuration::rubric-definition-preview', [
            'label' => 'Rubrique', 'groups' => [$this->group(null, $format)],
        ])->render();

        $this->assertStringContainsString($example, $html);
    }

    public function test_titles_are_escaped_in_the_preview(): void
    {
        $html = view('content-configuration::rubric-definition-preview', [
            'label' => '<script>alert(1)</script>', 'groups' => [$this->group('<img src=x onerror=alert(1)>', 'paragraph')],
        ])->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    public function test_migration_keeps_ids_associations_and_distinct_subtitles(): void
    {
        $equipment = Equipment::factory()->create();
        $rubric = Rubric::factory()->create(['label' => 'Control']);
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        $migration = require database_path('migrations/2026_11_21_203251_remove_code_from_rubrics_table.php');
        $migration->down();
        DB::table('rubrics')->where('id', $rubric->id)->update([
            'code' => 'legacy_control',
            'definition' => json_encode(['groups' => [
                ['key' => 'body', 'label' => 'Control', 'allowed_blocks' => ['paragraph']],
                ['key' => 'other', 'label' => 'Sous-titre conservé', 'allowed_blocks' => ['paragraph']],
            ]]),
        ]);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('rubrics', 'code'));
        $this->assertSame([$rubric->id], $equipment->fresh()->rubrics->modelKeys());
        $this->assertNull($rubric->fresh()->definition['groups'][0]['label']);
        $this->assertSame('Sous-titre conservé', $rubric->fresh()->definition['groups'][1]['label']);
    }

    private function signIn(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
    }

    /** @return array<string, mixed> */
    private function group(?string $title, string $format): array
    {
        return ['type' => 'group', 'data' => [
            'key' => 'body', 'label' => $title,
            'allowed_blocks' => [in_array($format, ['alarms', 'parameters', 'timers'], true) ? 'bullet_list' : $format],
            'item_format' => in_array($format, ['alarms', 'parameters', 'timers'], true) ? $format : 'text',
            'required' => true, 'max_depth' => 2, 'max_text_length' => 2000,
        ]];
    }

    /** Isole l'aperçu des champs de saisie présents sur la même page. */
    private function preview(string $html): string
    {
        preg_match('/<article data-rubric-preview.*?<\/article>/s', $html, $matches);
        $this->assertArrayHasKey(0, $matches);

        return $matches[0];
    }
}

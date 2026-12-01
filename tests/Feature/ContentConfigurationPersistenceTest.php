<?php

namespace Tests\Feature;

use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Application\SyncEquipmentRubrics;
use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Domain\FamilyScope;
use App\Modules\ContentConfiguration\Domain\InitialRubricDefinitions;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Database\Seeders\ContentConfigurationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContentConfigurationPersistenceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_existing_specialized_blocks_are_converted_without_changing_their_item_formats(): void
    {
        $rubric = Rubric::factory()->create();
        DB::table('rubrics')->where('id', $rubric->id)->update(['definition' => json_encode(['groups' => [
            ['key' => 'alarmas', 'allowed_blocks' => ['alarms']],
            ['key' => 'parametros', 'allowed_blocks' => ['parameters']],
            ['key' => 'timers', 'allowed_blocks' => ['timers']],
        ]])]);
        $migration = require database_path('migrations/2026_11_21_210236_convert_rubric_blocks_to_base_types.php');
        $migration->up();

        $groups = $rubric->fresh()->definition['groups'];
        $this->assertSame([['bullet_list'], ['bullet_list'], ['bullet_list']], array_column($groups, 'allowed_blocks'));
        $this->assertSame(['alarms', 'parameters', 'timers'], array_column($groups, 'item_format'));
        $this->assertSame(['alarmas', 'parametros', 'timers'], array_column($groups, 'key'));
    }

    /** Le seeder ne dépend d'aucun utilisateur, document ou équipement réel. */
    public function test_seven_initial_definitions_are_persisted_without_overwriting_admin_changes(): void
    {
        $this->seed(ContentConfigurationSeeder::class);
        $this->assertDatabaseCount('rubrics', 7);
        $this->assertDatabaseCount('equipments', 0);
        $this->assertDatabaseCount('rubric_families', 2);

        $control = Rubric::where('label', 'Control')->firstOrFail();
        $control->update(['label' => 'Control personnalisé']);
        $this->seed(ContentConfigurationSeeder::class);

        $this->assertDatabaseCount('rubrics', 7);
        $this->assertSame('Control personnalisé', $control->fresh()->label);
        $this->assertSame(['bullet_list'], Rubric::where('label', 'Parámetros')->firstOrFail()->definition['groups'][0]['allowed_blocks']);
        $this->assertSame(['bullet_list'], Rubric::where('label', 'Timers')->firstOrFail()->definition['groups'][0]['allowed_blocks']);
    }

    #[TestWith(['Condiciones marcha-paro', ['Marcha (AND)', 'Paro (OR)'], 'motor'])]
    #[TestWith(['Condiciones abrir-cerrar', ['Abrir (AND)', 'Cerrar (OR)'], 'valve'])]
    public function test_fixed_titles_and_required_lists_survive_database_round_trip(string $code, array $labels, string $family): void
    {
        $rubric = $this->initialRubric($code)->fresh();

        $this->assertSame($labels, array_column($rubric->compiledDefinition()->groups, 'label'));
        $this->assertSame([true, true], array_column($rubric->definition['groups'], 'required'));
        $this->assertSame([['nested_list'], ['nested_list']], array_column($rubric->definition['groups'], 'allowed_blocks'));
        $this->assertSame([$family], $rubric->families->pluck('family_code')->map(fn (EquipmentFamily $value): string => $value->value)->all());
    }

    public function test_shared_rubrics_are_not_duplicated_and_order_is_specific_to_each_equipment(): void
    {
        $valve = Equipment::factory()->create();
        $motor = Equipment::factory()->forFamily(EquipmentFamily::Motor)->create();
        $control = $this->initialRubric('Control');
        $alarms = $this->initialRubric('Alarmas');

        app(SyncEquipmentRubrics::class)->handle($valve, [$alarms->id, $control->id]);
        app(SyncEquipmentRubrics::class)->handle($motor, [$control->id, $alarms->id]);

        $this->assertSame([$alarms->id, $control->id], $valve->rubrics->modelKeys());
        $this->assertSame([$control->id, $alarms->id], $motor->rubrics->modelKeys());
        $this->assertDatabaseCount('rubrics', 2);
        $this->assertDatabaseCount('equipment_rubric', 4);
    }

    #[TestWith(['Condiciones marcha-paro', EquipmentFamily::Valve])]
    #[TestWith(['Condiciones abrir-cerrar', EquipmentFamily::Motor])]
    public function test_incompatible_associations_are_rejected_without_losing_the_previous_selection(string $code, EquipmentFamily $family): void
    {
        $equipment = Equipment::factory()->forFamily($family)->create();
        $control = $this->initialRubric('Control');
        $incompatible = $this->initialRubric($code);
        app(SyncEquipmentRubrics::class)->handle($equipment, [$control->id]);

        try {
            app(SyncEquipmentRubrics::class)->handle($equipment, [$incompatible->id]);
            $this->fail('Association incompatible acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rubrics', $exception->errors());
        }
        $this->assertSame([$control->id], $equipment->fresh()->rubrics->modelKeys());
    }

    public function test_native_eloquent_attach_also_enforces_the_family_restriction(): void
    {
        $valve = Equipment::factory()->create();
        $motorRubric = $this->initialRubric('Condiciones marcha-paro');
        $this->expectException(ValidationException::class);

        $valve->rubrics()->attach($motorRubric->id, ['position' => 0]);
    }

    public function test_existing_equipment_cannot_be_changed_to_an_incompatible_family(): void
    {
        $motor = Equipment::factory()->forFamily(EquipmentFamily::Motor)->create();
        app(SyncEquipmentRubrics::class)->handle($motor, [$this->initialRubric('Condiciones marcha-paro')->id]);
        try {
            $motor->update(['family_code' => EquipmentFamily::Valve]);
            $this->fail('Changement de famille incompatible accepté.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('family_code', $exception->errors());
        }
        $this->assertSame(EquipmentFamily::Motor, $motor->fresh()->family_code);
    }

    public function test_restricting_a_used_rubric_is_atomic_and_cannot_exclude_its_equipment(): void
    {
        $valve = Equipment::factory()->create();
        $rubric = $this->initialRubric('Control');
        app(SyncEquipmentRubrics::class)->handle($valve, [$rubric->id]);
        $input = [
            'label' => $rubric->label, 'definition' => $rubric->definition,
            'family_scope' => 'restricted', 'families' => ['motor'],
        ];
        try {
            app(SaveRubric::class)->handle($input, $rubric);
            $this->fail('Restriction incompatible acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('families', $exception->errors());
        }
        $this->assertSame(FamilyScope::All, $rubric->fresh()->family_scope);
        $this->assertDatabaseCount('rubric_families', 0);
        $this->assertDatabaseCount('equipment_rubric', 1);
    }

    public function test_an_allowed_family_cannot_be_removed_directly_while_it_is_used(): void
    {
        $rubric = $this->initialRubric('Condiciones marcha-paro');
        $motor = Equipment::factory()->forFamily(EquipmentFamily::Motor)->create();
        app(SyncEquipmentRubrics::class)->handle($motor, [$rubric->id]);
        $this->expectException(ValidationException::class);

        $rubric->families()->firstOrFail()->delete();
    }

    public function test_restrictions_can_be_updated_and_removed_without_leaving_obsolete_families(): void
    {
        $rubric = $this->initialRubric('Control');
        $input = [
            'label' => $rubric->label, 'definition' => $rubric->definition,
            'family_scope' => 'restricted', 'families' => ['motor', 'valve'],
        ];
        $restricted = app(SaveRubric::class)->handle($input, $rubric);

        $this->assertTrue($restricted->allowsFamily(EquipmentFamily::Motor));
        $this->assertTrue($restricted->allowsFamily(EquipmentFamily::Valve));
        $this->assertFalse($restricted->allowsFamily(EquipmentFamily::Indicator));
        $input['family_scope'] = 'all';
        $input['families'] = [];
        $unrestricted = app(SaveRubric::class)->handle($input, $restricted);

        $this->assertTrue($unrestricted->allowsFamily(EquipmentFamily::Indicator));
        $this->assertDatabaseCount('rubric_families', 0);
    }

    public function test_a_restricted_rubric_requires_at_least_one_known_family(): void
    {
        $input = app(InitialRubricDefinitions::class)->all()[0];
        $input['families'] = [];
        try {
            app(SaveRubric::class)->handle($input);
            $this->fail('Restriction sans famille acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('families', $exception->errors());
        }
        $input['families'] = ['unknown'];
        try {
            app(SaveRubric::class)->handle($input);
            $this->fail('Famille inconnue acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('families.0', $exception->errors());
        }
        $this->assertDatabaseCount('rubrics', 0);
    }

    public function test_duplicate_allowed_families_are_rejected_by_the_database(): void
    {
        $rubric = $this->initialRubric('Condiciones marcha-paro');
        $this->expectException(QueryException::class);

        $rubric->families()->create(['family_code' => 'motor']);
    }

    public function test_associations_can_be_reordered_and_removed_without_deleting_the_shared_rubric(): void
    {
        $equipment = Equipment::factory()->create();
        $rubrics = Rubric::factory()->count(2)->create();
        $action = app(SyncEquipmentRubrics::class);
        $action->handle($equipment, $rubrics->modelKeys());
        $action->handle($equipment, [$rubrics[1]->id, $rubrics[0]->id]);

        $this->assertSame([$rubrics[1]->id, $rubrics[0]->id], $equipment->rubrics->modelKeys());
        $this->assertSame([0, 1], $equipment->rubrics->pluck('pivot.position')->all());
        $action->handle($equipment, []);
        $this->assertDatabaseCount('equipment_rubric', 0);
        $this->assertDatabaseCount('rubrics', 2);
    }

    #[TestWith(['duplicate'])]
    #[TestWith(['missing'])]
    public function test_duplicate_or_missing_rubrics_do_not_partially_replace_the_selection(string $case): void
    {
        $equipment = Equipment::factory()->create();
        $rubric = Rubric::factory()->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        $ids = $case === 'duplicate' ? [$rubric->id, $rubric->id] : [$rubric->id, $rubric->id + 100];
        try {
            app(SyncEquipmentRubrics::class)->handle($equipment, $ids);
            $this->fail('Sélection invalide acceptée.');
        } catch (ValidationException) {
            $this->assertSame([$rubric->id], $equipment->fresh()->rubrics->modelKeys());
        }
    }

    #[TestWith(['equipments'])]
    public function test_duplicate_configuration_codes_are_rejected_by_the_database(string $table): void
    {
        $record = $table === 'equipments' ? Equipment::factory()->create() : Rubric::factory()->create();
        $this->expectException(QueryException::class);

        $record->replicate()->save();
    }

    public function test_duplicate_associations_are_rejected_by_the_database(): void
    {
        $equipment = Equipment::factory()->create();
        $rubric = Rubric::factory()->create();
        $equipment->rubrics()->attach($rubric->id, ['position' => 0]);
        $this->expectException(QueryException::class);

        $equipment->rubrics()->attach($rubric->id, ['position' => 1]);
    }

    public function test_dangling_associations_are_rejected_by_foreign_keys(): void
    {
        $this->expectException(QueryException::class);

        DB::table('equipment_rubric')->insert(['equipment_id' => 999, 'rubric_id' => 999, 'position' => 0]);
    }

    public function test_invalid_definitions_and_unknown_families_are_not_persisted(): void
    {
        $input = app(InitialRubricDefinitions::class)->all()[0];
        $input['definition']['groups'][0]['max_depth'] = 7;
        try {
            app(SaveRubric::class)->handle($input);
            $this->fail('Profondeur invalide acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('groups.0.max_depth', $exception->errors());
        }
        $this->assertDatabaseCount('rubrics', 0);
        // Le cast enum natif refuse la famille dès l'affectation, avant l'enregistrement.
        $this->expectException(\ValueError::class);

        Equipment::factory()->create(['family_code' => 'unknown']);
    }

    public function test_deleting_an_equipment_removes_only_its_associations(): void
    {
        $equipment = Equipment::factory()->create();
        $rubric = Rubric::factory()->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);

        $equipment->delete();

        $this->assertDatabaseCount('equipments', 0);
        $this->assertDatabaseCount('equipment_rubric', 0);
        $this->assertDatabaseHas('rubrics', ['id' => $rubric->id]);
    }

    public function test_a_used_rubric_cannot_be_deleted(): void
    {
        $equipment = Equipment::factory()->create();
        $rubric = Rubric::factory()->create();
        app(SyncEquipmentRubrics::class)->handle($equipment, [$rubric->id]);
        $this->expectException(QueryException::class);

        $rubric->delete();
    }

    /** Cherche une définition explicite dans le catalogue métier initial. */
    private function initialRubric(string $code): Rubric
    {
        $definition = collect(app(InitialRubricDefinitions::class)->all())->firstWhere('label', $code);

        return app(SaveRubric::class)->handle($definition);
    }
}

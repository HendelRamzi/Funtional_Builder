<?php

namespace Tests\Feature;

use App\Modules\ContentConfiguration\Application\CompileRubricDefinition;
use App\Modules\ContentConfiguration\Domain\BlockRegistry;
use App\Modules\ContentConfiguration\Domain\InitialRubricDefinitions;
use App\Modules\ContentConfiguration\Presentation\Livewire\RubricForm;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContentConfigurationTest extends TestCase
{
    #[TestWith(['bullet_list'])]
    #[TestWith(['numbered_list'])]
    #[TestWith(['nested_list'])]
    public function test_typing_a_list_proposal_adds_one_optional_empty_row(string $format): void
    {
        $page = Livewire::test(RubricForm::class, ['definition' => $this->definition([$format])]);
        $block = array_key_first($page->get('data.content.body'));
        $path = "data.content.body.$block.data.items";
        $items = $page->get($path);
        $this->assertCount(1, $items);
        $key = array_key_first($items);
        $this->assertTrue($items[$key]['_placeholder']);
        $page->set($path.'.'.$key.'.text', 'Première ligne');
        $items = $page->get($path);
        $this->assertCount(2, $items);
        $this->assertFalse($items[$key]['_placeholder']);
        $next = array_key_last($items);
        $this->assertTrue($items[$next]['_placeholder']);
        $page->set($path.'.'.$key.'.text', 'Première ligne complétée');
        $this->assertCount(2, $page->get($path));
        $page->set($path.'.'.$next.'.text', 'Deuxième ligne');
        $this->assertCount(3, $page->get($path));
        $proposal = array_key_last($page->get($path));
        $page->set($path.'.'.$key.'.text', 'Première ligne révisée');
        $this->assertSame([$key, $next, $proposal], array_keys($page->get($path)));
        $page->callAction(TestAction::make('reorder')->schemaComponent("content.body.$block.data.items", 'form'),
            arguments: ['items' => [$proposal, $next, $key]])->assertHasNoErrors();
        $this->assertSame([$next, $key, $proposal], array_keys($page->get($path)));
        $page->call('submit')->assertHasNoErrors()
            ->assertDispatched('rubric-content-submitted', function (string $event, array $params): bool {
                $rows = $params['content']['body'][0]['data']['items'];

                return count($rows) === 2 && array_column($rows, 'text') === ['Deuxième ligne', 'Première ligne révisée']
                    && ! str_contains(json_encode($params['content']), '_placeholder');
            });
    }

    public function test_an_unused_list_proposal_does_not_block_submission(): void
    {
        $definition = $this->definition(['bullet_list']);
        $definition['groups'][0]['required'] = false;
        $page = Livewire::test(RubricForm::class, ['definition' => $definition]);
        $page->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted',
            fn (string $event, array $params): bool => $params['content']['body'][0]['data']['items'] === []);
    }

    public function test_placeholder_marker_cannot_skip_validation_for_a_nonempty_line(): void
    {
        $definition = $this->definition(['bullet_list']);
        $definition['groups'][0]['max_text_length'] = 5;
        $page = Livewire::test(RubricForm::class, [
            'definition' => $definition,
            'content' => ['body' => [['type' => 'bullet_list', 'data' => ['items' => [[
                'text' => 'Texte trop long', '_placeholder' => true,
            ]]]]]],
        ]);
        $block = array_key_first($page->get('data.content.body'));
        $row = array_key_first($page->get("data.content.body.$block.data.items"));
        $page->call('submit')->assertHasErrors(["data.content.body.$block.data.items.$row.text" => 'max']);
    }

    public function test_disabling_an_alarm_delay_hides_and_clears_the_value(): void
    {
        $definition = $this->definition(['bullet_list']);
        $definition['groups'][0]['item_format'] = 'alarms';
        $page = Livewire::test(RubricForm::class, [
            'definition' => $definition, 'content' => ['body' => [['type' => 'bullet_list', 'data' => [
                'unit' => '%', 'alarms' => [['code' => 'AH', 'value' => 100, 'delay' => 20]],
            ]]]],
        ]);
        $block = array_key_first($page->get('data.content.body'));
        $alarm = array_key_first($page->get("data.content.body.$block.data.alarms"));
        $path = "content.body.$block.data.alarms.$alarm";
        $this->assertSame(1, $page->get('data.'.$path.'.delay_enabled'));
        $page->assertFormFieldVisible($path.'.delay')->set('data.'.$path.'.delay_enabled', 0)
            ->assertFormFieldHidden($path.'.delay');
        $this->assertNull($page->get('data.'.$path.'.delay'));
        $page->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted', function (string $event, array $params): bool {
            $alarm = $params['content']['body'][0]['data']['alarms'][0];

            return $alarm['delay'] === null && ! array_key_exists('delay_enabled', $alarm);
        });
    }

    public function test_an_enabled_alarm_delay_requires_a_value_of_at_least_one_second(): void
    {
        $definition = $this->definition(['bullet_list']);
        $definition['groups'][0]['item_format'] = 'alarms';
        $page = Livewire::test(RubricForm::class, [
            'definition' => $definition, 'content' => ['body' => [['type' => 'bullet_list', 'data' => [
                'unit' => '%', 'alarms' => [['code' => 'AH', 'value' => 100, 'delay' => null]],
            ]]]],
        ]);
        $block = array_key_first($page->get('data.content.body'));
        $alarm = array_key_first($page->get("data.content.body.$block.data.alarms"));
        $path = "content.body.$block.data.alarms.$alarm";
        $page->assertFormFieldHidden($path.'.delay')->set('data.'.$path.'.delay_enabled', 1)
            ->assertFormFieldVisible($path.'.delay')->call('submit')->assertHasErrors(['data.'.$path.'.delay' => 'required']);
        $page->set('data.'.$path.'.delay', 0)->call('submit')->assertHasErrors(['data.'.$path.'.delay' => 'min']);
        $page->set('data.'.$path.'.delay', 1)->call('submit')->assertHasNoErrors();
    }

    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([3])]
    #[TestWith([4])]
    #[TestWith([5])]
    #[TestWith([6])]
    public function test_all_initial_rubric_groups_have_a_fixed_block_structure(int $index): void
    {
        $initial = app(InitialRubricDefinitions::class)->all()[$index];
        $definition = ['label' => $initial['label'], 'groups' => $initial['definition']['groups']];
        $page = Livewire::test(RubricForm::class, ['definition' => $definition]);
        foreach ($definition['groups'] as $group) {
            $path = 'content.'.$group['key'];
            $page->assertFormFieldExists($path, fn ($field): bool => ! $field->isAddable() && ! $field->isDeletable() && ! $field->isReorderable());
            $this->assertCount(1, $page->get('data.'.$path));
        }
    }

    public function test_a_group_cannot_receive_a_second_content_block(): void
    {
        Livewire::test(RubricForm::class, ['definition' => $this->definition(), 'content' => ['body' => [
            ['type' => 'paragraph', 'data' => ['text' => 'Premier']],
            ['type' => 'paragraph', 'data' => ['text' => 'Second']],
        ]]])->call('submit')->assertHasErrors(['data.content.body' => 'max'])
            ->assertNotDispatched('rubric-content-submitted');
    }

    public function test_only_the_four_base_blocks_are_available(): void
    {
        $this->assertSame(['paragraph', 'bullet_list', 'numbered_list', 'nested_list'], array_keys(app(BlockRegistry::class)->options()));
    }

    public function test_a_group_cannot_allow_more_than_one_format(): void
    {
        $this->expectException(ValidationException::class);

        app(CompileRubricDefinition::class)->handle($this->definition(['paragraph', 'nested_list']));
    }

    #[TestWith(['parameters', 'P'])]
    #[TestWith(['timers', 'T'])]
    public function test_structured_rubrics_use_simple_lists_and_preserve_their_fields(string $format, string $prefix): void
    {
        $definition = $this->definition(['bullet_list']);
        $definition['groups'][0]['item_format'] = $format;
        Livewire::test(RubricForm::class, [
            'definition' => $definition,
            'content' => ['body' => [['type' => 'bullet_list', 'data' => ['items' => [
                ['value' => '5 s', 'description' => 'Tiempo de apertura'],
                ['value' => '10 s', 'description' => 'Tiempo de cierre'],
            ]]]]],
        ])->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted', function (string $event, array $params) use ($prefix): bool {
            $items = $params['content']['body'][0]['data']['items'];

            return $items[0]['code'] === $prefix.'01' && $items[1]['code'] === $prefix.'02'
                && $items[0]['value'] === '5 s' && $items[0]['description'] === 'Tiempo de apertura';
        });
    }

    /** Aucune fixture de document ni de révision, ni même d’utilisateur. */
    public function test_the_same_definition_generates_independent_forms_without_other_modules(): void
    {
        $first = Livewire::test(RubricForm::class, [
            'definition' => $this->definition(),
            'content' => ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Vanne XV-101']]]],
        ])->assertSuccessful()->call('submit')->assertHasNoErrors();
        $first->assertDispatched('rubric-content-submitted', fn (string $event, array $params): bool => $params['rubricId'] === null && $params['content'] == [
            'body' => [['type' => 'paragraph', 'data' => ['text' => 'Vanne XV-101']]],
        ]);

        Livewire::test(RubricForm::class, [
            'definition' => $this->definition(),
            'content' => ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Moteur M-201']]]],
        ])->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted', fn (string $event, array $params): bool => $params['rubricId'] === null && $params['content'] == [
            'body' => [['type' => 'paragraph', 'data' => ['text' => 'Moteur M-201']]],
        ]);
    }

    #[TestWith(['groups.0.allowed_blocks.0', 'execute_php', 'groups.0.allowed_blocks.0'])]
    #[TestWith(['groups.0.max_depth', 0, 'groups.0.max_depth'])]
    #[TestWith(['groups.0.max_depth', 7, 'groups.0.max_depth'])]
    #[TestWith(['groups.0.key', 'body.injected', 'groups.0.key'])]
    public function test_invalid_configuration_is_rejected_before_rendering(string $path, mixed $value, string $error): void
    {
        $definition = $this->definition();
        Arr::set($definition, $path, $value);

        try {
            app(CompileRubricDefinition::class)->handle($definition);
            $this->fail('La configuration invalide a été acceptée.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($error, $exception->errors());
        }
    }

    public function test_duplicate_group_keys_are_rejected(): void
    {
        $definition = $this->definition();
        $definition['groups'][] = $definition['groups'][0];
        $this->expectException(ValidationException::class);

        app(CompileRubricDefinition::class)->handle($definition);
    }

    public function test_an_unallowed_content_block_cannot_be_submitted(): void
    {
        Livewire::test(RubricForm::class, [
            'definition' => $this->definition(),
            'content' => ['body' => [['type' => 'heading', 'data' => ['text' => 'Titre interdit']]]],
        ])->call('submit')->assertHasErrors(['data.content.body'])->assertNotDispatched('rubric-content-submitted');
    }

    public function test_required_groups_cannot_be_submitted_empty(): void
    {
        Livewire::test(RubricForm::class, ['definition' => $this->definition()])
            ->set('data.content.body', [])
            ->call('submit')->assertHasErrors(['data.content.body' => 'min'])->assertNotDispatched('rubric-content-submitted');
    }

    public function test_optional_groups_can_be_left_empty(): void
    {
        $definition = $this->definition();
        $definition['groups'][0]['required'] = false;

        Livewire::test(RubricForm::class, ['definition' => $definition])
            ->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted');
    }

    public function test_configured_text_length_is_enforced_on_the_generated_field(): void
    {
        $definition = $this->definition();
        $definition['groups'][0]['max_text_length'] = 5;
        $page = Livewire::test(RubricForm::class, [
            'definition' => $definition,
            'content' => ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Texte trop long']]]],
        ]);
        $key = array_key_first($page->get('data.content.body'));

        $page->call('submit')->assertHasErrors(["data.content.body.$key.data.text" => 'max'])
            ->assertNotDispatched('rubric-content-submitted');
    }

    public function test_lists_accept_the_configured_depth(): void
    {
        $definition = $this->definition(['nested_list']);
        $definition['groups'][0]['max_depth'] = 3;
        $content = ['body' => [['type' => 'nested_list', 'data' => ['items' => [[
            'text' => 'Niveau 1', 'show_bullet' => true, 'children' => [[
                'text' => 'Libellé libre', 'show_bullet' => false, 'children' => [[
                    'text' => 'Niveau 3', 'show_bullet' => true,
                ]],
            ]],
        ]]]]]];

        Livewire::test(RubricForm::class, ['definition' => $definition, 'content' => $content])
            ->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted');
    }

    public function test_injected_children_beyond_the_configured_depth_are_rejected(): void
    {
        $definition = $this->definition(['nested_list']);
        $definition['groups'][0]['max_depth'] = 1;
        $content = ['body' => [['type' => 'nested_list', 'data' => ['items' => [[
            'text' => 'Niveau 1', 'children' => [['text' => 'Sous-liste interdite']],
        ]]]]]];

        Livewire::test(RubricForm::class, ['definition' => $definition, 'content' => $content])
            ->call('submit')->assertHasErrors(['data.content.body'])->assertNotDispatched('rubric-content-submitted');
    }

    public function test_the_browser_cannot_expand_the_allowed_block_catalogue(): void
    {
        $page = Livewire::test(RubricForm::class, ['definition' => $this->definition()]);
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set('definition.groups.0.allowed_blocks', ['heading']);
    }

    public function test_alarm_values_remain_structured_and_validated(): void
    {
        Livewire::test(RubricForm::class, [
            'definition' => array_replace_recursive($this->definition(['bullet_list']), ['groups' => [['item_format' => 'alarms']]]),
            'content' => ['body' => [['type' => 'bullet_list', 'data' => ['unit' => '%', 'alarms' => [
                ['code' => 'AH', 'value' => 100, 'delay' => 20], ['code' => 'AL', 'value' => 15, 'delay' => null],
            ]]]]],
        ])->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted');
    }

    /** @param array<string> $blocks
     * @return array<string, mixed>
     */
    private function definition(array $blocks = ['paragraph']): array
    {
        return [
            'label' => 'Généralités',
            'groups' => [['key' => 'body', 'label' => 'Contenu', 'allowed_blocks' => $blocks]],
        ];
    }
}

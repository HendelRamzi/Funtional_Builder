<?php

namespace Tests\Feature;

use App\Modules\ContentConfiguration\Application\CompileRubricDefinition;
use App\Modules\ContentConfiguration\Presentation\Livewire\RubricForm;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContentConfigurationTest extends TestCase
{
    /** Aucune fixture de document ni de révision, ni même d’utilisateur. */
    public function test_the_same_definition_generates_independent_forms_without_other_modules(): void
    {
        $first = Livewire::test(RubricForm::class, [
            'definition' => $this->definition(),
            'content' => ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Vanne XV-101']]]],
        ])->assertSuccessful()->call('submit')->assertHasNoErrors();
        $first->assertDispatched('rubric-content-submitted', fn (string $event, array $params): bool => $params['code'] === 'generalites' && $params['content'] == [
            'body' => [['type' => 'paragraph', 'data' => ['text' => 'Vanne XV-101']]],
        ]);

        Livewire::test(RubricForm::class, [
            'definition' => $this->definition(),
            'content' => ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Moteur M-201']]]],
        ])->call('submit')->assertHasNoErrors()->assertDispatched('rubric-content-submitted', fn (string $event, array $params): bool => $params['code'] === 'generalites' && $params['content'] == [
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
            'definition' => $this->definition(['alarms']),
            'content' => ['body' => [['type' => 'alarms', 'data' => ['alarms' => [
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
            'code' => 'generalites', 'label' => 'Généralités',
            'groups' => [['key' => 'body', 'label' => 'Contenu', 'allowed_blocks' => $blocks]],
        ];
    }
}

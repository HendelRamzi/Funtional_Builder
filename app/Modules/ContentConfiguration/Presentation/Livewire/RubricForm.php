<?php

namespace App\Modules\ContentConfiguration\Presentation\Livewire;

use App\Modules\ContentConfiguration\Application\CompileRubricDefinition;
use App\Modules\ContentConfiguration\Presentation\Filament\RubricFormGenerator;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Composant embarquable : reçoit une définition et restitue un contenu validé. */
class RubricForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    #[Locked]
    public array $definition = [];

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $content
     */
    public function mount(array $definition, array $content = []): void
    {
        $this->definition = app(CompileRubricDefinition::class)->handle($definition)->toArray();
        $this->form->fill(['content' => $content]);
    }

    public function form(Schema $schema): Schema
    {
        $definition = app(CompileRubricDefinition::class)->handle($this->definition);

        return $schema->statePath('data')->components(app(RubricFormGenerator::class)->generate($definition));
    }

    /** Le module consommateur choisira lui-même comment utiliser ces données. */
    public function submit(): void
    {
        $content = $this->form->getState()['content'] ?? [];
        $this->dispatch('rubric-content-submitted', rubricId: $this->definition['id'], content: $content);
    }

    public function render(): View
    {
        return view('content-configuration::rubric-form');
    }
}

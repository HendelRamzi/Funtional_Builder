<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use App\Modules\ContentConfiguration\Domain\EquipmentText;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class CatalogueRubricBuilder extends Builder
{
    protected Closure $cataloguePositions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerActions([fn (CatalogueRubricBuilder $component): Action => $component->getAddEquipmentTextAction()]);
        $this->aboveLabel(fn (CatalogueRubricBuilder $component): array => [$component->getAction('addEquipmentText')]);
    }

    public function getAddAction(): Action
    {
        return parent::getAddAction()
            ->schema(function (array $arguments, CatalogueRubricBuilder $component): array {
                $block = $component->getBlock($arguments['block'] ?? '');

                return $block?->hasMeta('editor_schema')
                    ? ($block->getMeta('editor_schema'))()
                    : ($block?->getClone()->getDefaultChildComponents() ?? []);
            })
            ->visible(fn (CatalogueRubricBuilder $component): bool => $component->isAddable() && $component->getBlockPickerBlocks() !== []);
    }

    private function getAddEquipmentTextAction(): Action
    {
        return $this->getAddAction()
            ->name('addEquipmentText')->arguments(['block' => EquipmentText::BLOCK])
            ->label(__('Ajouter un texte'))->icon(Heroicon::OutlinedDocumentText)
            ->modalHeading(__('Ajouter un texte d’équipement'))
            ->livewireClickHandlerEnabled()
            ->visible(fn (CatalogueRubricBuilder $component): bool => $component->canAddEquipmentText())
            ->authorize(fn (CatalogueRubricBuilder $component, array $arguments): bool => ($arguments['block'] ?? null) === EquipmentText::BLOCK && $component->canAddEquipmentText());
    }

    private function canAddEquipmentText(): bool
    {
        if (! $this->isAddable()) {
            return false;
        }

        return in_array(EquipmentText::BLOCK, array_map(fn (Block $block): string => $block->getName(), parent::getBlockPickerBlocks()), true);
    }

    public function cataloguePositions(Closure $positions): static
    {
        $this->cataloguePositions = $positions;

        return $this;
    }

    public function getBlockPickerBlocks(): array
    {
        $blocks = array_filter(parent::getBlockPickerBlocks(), fn (Block $block): bool => $block->getName() !== EquipmentText::BLOCK);
        if (count($blocks) < 2) {
            return $blocks;
        }

        $positions = ($this->cataloguePositions)();

        return collect($blocks)
            ->sortBy(fn (Block $block): int => self::position($block->getName(), $positions))
            ->all();
    }

    public function getEditAction(): Action
    {
        return parent::getEditAction()
            ->fillForm(function (array $arguments, CatalogueRubricBuilder $component): array {
                $item = $component->getRawState()[$arguments['item']] ?? [];
                if ($component->getBlock($item['type'] ?? '')?->hasMeta('editor_schema')) {
                    return $item['data'] ?? [];
                }

                return $component->getState()[$arguments['item']]['data'] ?? [];
            })
            ->schema(function (array $arguments, CatalogueRubricBuilder $component): array {
                $type = $component->getRawState()[$arguments['item']]['type'] ?? '';
                $block = $component->getBlock($type);

                return $block?->hasMeta('editor_schema')
                    ? ($block->getMeta('editor_schema'))()
                    : ($component->getChildSchema($arguments['item'])?->getClone()->getComponents(withHidden: true) ?? []);
            })
            ->modalHeading(fn (array $arguments): string => $this->usesAlarmEditor($arguments)
                ? __('Modifier les alarmes')
                : __('filament-forms::components.builder.actions.edit.modal.heading'))
            ->stickyModalFooter(fn (array $arguments): bool => $this->usesAlarmEditor($arguments))
            ->modalFooterActionsAlignment(fn (array $arguments): Alignment => $this->usesAlarmEditor($arguments) ? Alignment::End : Alignment::Start)
            ->modalSubmitActionLabel(fn (array $arguments): string => $this->usesAlarmEditor($arguments)
                ? __('Enregistrer les modifications')
                : __('filament-forms::components.builder.actions.edit.modal.actions.save.label'));
    }

    private function usesAlarmEditor(array $arguments): bool
    {
        $type = $this->getRawState()[$arguments['item'] ?? '']['type'] ?? null;

        return is_string($type) && (bool) $this->getBlock($type)?->getMeta('alarm_editor');
    }

    public function sortStateByCatalogue(): void
    {
        $state = $this->getRawState() ?? [];
        if (count($state) < 2) {
            return;
        }

        $positions = ($this->cataloguePositions)();
        // Préserve les clés utilisées par les commentaires, les modales et le suivi de révision.
        uasort($state, fn (array $left, array $right): int => self::position($left['type'], $positions) <=> self::position($right['type'], $positions));
        $this->rawState($state);
    }

    private static function position(string $block, array $positions): int
    {
        return $positions[Str::after($block, 'rubric_')] ?? PHP_INT_MAX;
    }
}

<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use Closure;
use Filament\Forms\Components\Builder;
use Illuminate\Support\Str;

class CatalogueRubricBuilder extends Builder
{
    protected Closure $cataloguePositions;

    public function cataloguePositions(Closure $positions): static
    {
        $this->cataloguePositions = $positions;

        return $this;
    }

    public function getBlockPickerBlocks(): array
    {
        $blocks = parent::getBlockPickerBlocks();
        if (count($blocks) < 2) {
            return $blocks;
        }

        $positions = ($this->cataloguePositions)();

        return collect($blocks)
            ->sortBy(fn (Builder\Block $block): int => self::position($block->getName(), $positions))
            ->all();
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

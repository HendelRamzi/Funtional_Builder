<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use Closure;
use Filament\Forms\Components\Builder;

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
            ->sortBy(fn (Builder\Block $block): int => $positions[$block->getName()] ?? PHP_INT_MAX)
            ->all();
    }
}

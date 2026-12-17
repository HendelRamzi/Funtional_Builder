<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;

/** Présentation commune des commandes natives, sans remplacer leur comportement Alpine. */
final class CollapseActions
{
    public static function collapse(Action $action): Action
    {
        return $action->label(__('Tout réduire'))->icon(Heroicon::ChevronDoubleUp)
            ->button()->outlined()->color('gray')->size(Size::Small);
    }

    public static function expand(Action $action): Action
    {
        return $action->label(__('Tout déplier'))->icon(Heroicon::ChevronDoubleDown)
            ->button()->outlined()->color('gray')->size(Size::Small);
    }
}

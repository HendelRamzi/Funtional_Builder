<?php

namespace App\Filament\Pages;

use App\Modules\ContentConfiguration\Application\ReorderRubricCatalogue;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class RubricCatalogueOrder extends CatalogueOrderPage
{
    protected ?string $subheading = 'Glissez les rubriques pour changer leur ordre.';

    protected function catalogueQuery(): Builder
    {
        return Rubric::query()->inCatalogueOrder();
    }

    protected function columnLabel(): string
    {
        return __('Rubrique');
    }

    protected function emptyHeading(): string
    {
        return __('Aucune rubrique dans le catalogue');
    }

    protected function settingsUrl(): string
    {
        return Settings::getUrl();
    }

    protected function savedTitle(): string
    {
        return __('Ordre des rubriques enregistré');
    }

    protected function saveOrder(array $order): bool
    {
        return app(ReorderRubricCatalogue::class)->handle(auth()->user(), $this->catalogueIds, $order);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ordre des rubriques');
    }
}

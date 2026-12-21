<?php

namespace App\Filament\Pages;

use App\Modules\FunctionalDocuments\Application\ReorderSectionCatalogue;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class FunctionalSectionOrder extends CatalogueOrderPage
{
    protected static ?string $slug = 'settings/functionales/sections/order';

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return __('Glissez les sections pour changer leur ordre.');
    }

    protected function catalogueQuery(): Builder
    {
        return DocumentSectionType::query()->inCatalogueOrder();
    }

    protected function columnLabel(): string
    {
        return __('Section');
    }

    protected function emptyHeading(): string
    {
        return __('Aucune section dans le catalogue');
    }

    protected function settingsUrl(): string
    {
        return FunctionalSettings::getUrl();
    }

    protected function savedTitle(): string
    {
        return __('Ordre des sections enregistré');
    }

    protected function saveOrder(array $order): bool
    {
        return app(ReorderSectionCatalogue::class)->handle(auth()->user(), $this->catalogueIds, $order);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ordre des sections');
    }
}

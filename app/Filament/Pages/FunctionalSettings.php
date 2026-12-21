<?php

namespace App\Filament\Pages;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Support\Icons\Heroicon;

class FunctionalSettings extends Settings
{
    protected static ?string $slug = 'settings/functionales';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return static::canManageCatalogue();
    }

    protected function getViewData(): array
    {
        return [
            'category' => __('Functionales'),
            'settings' => [
                [
                    'title' => __('Modifier les sections'),
                    'description' => __('Ajoutez, renommez ou retirez les sections proposées dans les documents fonctionnels.'),
                    'icon' => Heroicon::OutlinedListBullet,
                    'url' => FunctionalSectionSettings::getUrl(),
                ],
                [
                    'title' => __('Ordonner les sections'),
                    'description' => __('Définissez l’ordre des sections dans les fonctionnels et les exports Word.'),
                    'icon' => Heroicon::OutlinedBarsArrowUp,
                    'url' => DocumentSectionType::query()->exists() ? FunctionalSectionOrder::getUrl() : null,
                ],
            ],
        ];
    }
}

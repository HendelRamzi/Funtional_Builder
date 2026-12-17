<?php

namespace App\Filament\Pages;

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
            ],
        ];
    }
}

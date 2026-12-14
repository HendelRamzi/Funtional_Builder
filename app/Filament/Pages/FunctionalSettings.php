<?php

namespace App\Filament\Pages;

use Filament\Support\Icons\Heroicon;

class FunctionalSettings extends Settings
{
    protected static ?string $slug = 'settings/functionales';

    protected static bool $shouldRegisterNavigation = false;

    protected function getViewData(): array
    {
        return [
            'category' => 'Functionales',
            'settings' => [
                [
                    'title' => 'Modifier les sections',
                    'description' => 'Ajoutez, renommez ou retirez les sections proposées dans les documents fonctionnels.',
                    'icon' => Heroicon::OutlinedListBullet,
                    'url' => FunctionalSectionSettings::getUrl(),
                ],
            ],
        ];
    }
}

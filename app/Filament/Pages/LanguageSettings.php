<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class LanguageSettings extends Page
{
    protected static ?string $slug = 'settings/language';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.language-settings';

    public static function canAccess(): bool
    {
        return Settings::canAccess();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Langue de l’interface');
    }

    public function getBreadcrumbs(): array
    {
        return [Settings::getUrl() => __('Paramètres')];
    }
}

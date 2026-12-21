<?php

namespace App\Filament\Pages;

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;

    protected string $view = 'filament.pages.settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(AccessPermission::PanelAccess->value) ?? false;
    }

    public static function canManageCatalogue(): bool
    {
        return auth()->user()?->can(AccessPermission::RubricsReorder->value) ?? false;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Paramètres');
    }

    #[Unexposed]
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [
            Settings::getRouteName(),
            FunctionalSettings::getRouteName(),
            FunctionalSectionSettings::getRouteName(),
            FunctionalSectionOrder::getRouteName(),
            LanguageSettings::getRouteName(),
            WordExportSettings::getRouteName(),
            WordTemplateSettings::getRouteName(),
        ];
    }

    #[Unexposed]
    public function getSubNavigation(): array
    {
        $items = static::canManageCatalogue() ? [
            NavigationItem::make(__('Rubriques'))
                ->icon(Heroicon::OutlinedListBullet)
                ->url(Settings::getUrl())
                ->isActiveWhen(fn (): bool => static::class === self::class),
            NavigationItem::make(__('Functionales'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->url(FunctionalSettings::getUrl())
                ->isActiveWhen(fn (): bool => static::class === FunctionalSettings::class),
        ] : [];
        if (WordExportSettings::canAccess()) {
            $items[] = NavigationItem::make(__('Export Word'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->url(WordExportSettings::getUrl())
                ->isActiveWhen(fn (): bool => static::class === WordExportSettings::class);
        }

        return $items;
    }

    protected function getViewData(): array
    {
        return [
            'category' => __('Rubriques'),
            'settings' => static::canManageCatalogue() ? [
                [
                    'title' => __('Ordonner les rubriques'),
                    'description' => __('Définissez l’ordre commun du catalogue et du menu « Ajouter une rubrique ».'),
                    'icon' => Heroicon::OutlinedBarsArrowUp,
                    'url' => Rubric::query()->exists() ? RubricCatalogueOrder::getUrl() : null,
                ],
                [
                    'title' => __('Temporizadores'),
                    'description' => __('Personnalisez le texte du retard d’activation des alarmes.'),
                    'icon' => Heroicon::OutlinedClock,
                    'url' => Temporizadores::getUrl(),
                ],
            ] : [],
            'preferences' => [
                'title' => __('Langue de l’interface'),
                'description' => __('Choisissez votre langue préférée pour utiliser l’application.'),
                'icon' => Heroicon::OutlinedLanguage,
                'url' => LanguageSettings::getUrl(),
            ],
        ];
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('Paramètres');
    }
}

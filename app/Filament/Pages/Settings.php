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

class Settings extends Page
{
    protected static ?string $title = 'Paramètres';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;

    protected string $view = 'filament.pages.settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(AccessPermission::RubricsReorder->value) ?? false;
    }

    #[Unexposed]
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [Settings::getRouteName(), FunctionalSettings::getRouteName(), FunctionalSectionSettings::getRouteName()];
    }

    #[Unexposed]
    public function getSubNavigation(): array
    {
        return [
            NavigationItem::make('Rubriques')
                ->icon(Heroicon::OutlinedListBullet)
                ->url(Settings::getUrl())
                ->isActiveWhen(fn (): bool => static::class === self::class),
            NavigationItem::make('Functionales')
                ->icon(Heroicon::OutlinedDocumentText)
                ->url(FunctionalSettings::getUrl())
                ->isActiveWhen(fn (): bool => static::class === FunctionalSettings::class),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'category' => 'Rubriques',
            'settings' => [
                [
                    'title' => 'Ordonner les rubriques',
                    'description' => 'Définissez l’ordre commun du catalogue et du menu « Ajouter une rubrique ».',
                    'icon' => Heroicon::OutlinedBarsArrowUp,
                    'url' => Rubric::query()->exists() ? RubricCatalogueOrder::getUrl() : null,
                ],
                [
                    'title' => 'Temporizadores',
                    'description' => 'Personnalisez le texte du retard d’activation des alarmes.',
                    'icon' => Heroicon::OutlinedClock,
                    'url' => Temporizadores::getUrl(),
                ],
            ],
        ];
    }
}

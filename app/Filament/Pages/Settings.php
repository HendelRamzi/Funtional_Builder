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
    public function getSubNavigation(): array
    {
        return [
            NavigationItem::make('Rubriques')
                ->icon(Heroicon::OutlinedListBullet)
                ->url(static::getUrl())
                ->isActiveWhen(fn (): bool => true),
        ];
    }

    public function hasRubrics(): bool
    {
        return Rubric::query()->exists();
    }
}

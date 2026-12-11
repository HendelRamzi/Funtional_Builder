<?php

namespace App\Filament\Pages;

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Settings extends Page
{
    protected static ?string $title = 'Paramètres';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected string $view = 'filament.pages.settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(AccessPermission::RubricsReorder->value) ?? false;
    }

    public function hasRubrics(): bool
    {
        return Rubric::query()->exists();
    }
}

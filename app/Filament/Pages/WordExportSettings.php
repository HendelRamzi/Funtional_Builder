<?php

namespace App\Filament\Pages;

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class WordExportSettings extends Settings
{
    protected static ?string $slug = 'settings/word-export';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->can(AccessPermission::PanelAccess->value)
            && ($user->isSuperAdmin() || ($user->can(AccessPermission::ProjectsUpdate->value) && $user->hasRole(ApplicationRole::ProjectManager->value)));
    }

    public function getTitle(): string|Htmlable
    {
        return __('Export Word');
    }

    protected function getViewData(): array
    {
        return [
            'category' => __('Modèles Word'),
            'settings' => [
                [
                    'title' => __('Gérer les modèles Word'),
                    'description' => __('Choisissez le modèle Word utilisé pour les exports de chaque projet.'),
                    'icon' => Heroicon::OutlinedDocumentArrowDown,
                    'url' => WordTemplateSettings::getUrl(),
                ],
            ],
        ];
    }
}

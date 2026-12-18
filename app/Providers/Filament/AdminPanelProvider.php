<?php

namespace App\Providers\Filament;

use Althinect\FilamentSpatieRolesPermissions\FilamentSpatieRolesPermissionsPlugin;
use App\Http\Controllers\UpdateInterfaceLocale;
use App\Http\Middleware\SetInterfaceLocale;
use Filament\AvatarProviders\UiAvatarsProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->sidebarFullyCollapsibleOnDesktop()
            ->defaultAvatarProvider(fn (): string => app()->environmentPath() !== base_path()
                ? LocalAvatarProvider::class
                : UiAvatarsProvider::class)
            ->authenticatedRoutes(fn () => Route::post('/preferences/language', UpdateInterfaceLocale::class)->name('preferences.language'))
            ->renderHook(PanelsRenderHook::TOPBAR_END, fn () => view('filament.pages.partials.language-switcher'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->plugin(FilamentSpatieRolesPermissionsPlugin::make())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverResources(
                in: app_path('Modules/ContentConfiguration/Presentation/Filament/Resources'),
                for: 'App\Modules\ContentConfiguration\Presentation\Filament\Resources',
            )
            ->discoverResources(in: app_path('Modules/Projects/Presentation/Filament/Resources'), for: 'App\Modules\Projects\Presentation\Filament\Resources')
            ->discoverResources(in: app_path('Modules/FunctionalDocuments/Presentation/Filament/Resources'), for: 'App\Modules\FunctionalDocuments\Presentation\Filament\Resources')
            ->databaseNotifications()
            ->discoverResources(in: app_path('Modules/Requests/Presentation/Filament/Resources'), for: 'App\\Modules\\Requests\\Presentation\\Filament\\Resources')
            ->discoverResources(in: app_path('Modules/AccessControl/Presentation/Filament/Resources'), for: 'App\\Modules\\AccessControl\\Presentation\\Filament\\Resources')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([SetInterfaceLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

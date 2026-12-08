<?php

namespace App\Providers\Filament;

use App\Filament\AdminNavigation;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetLocale;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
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
            ->brandName('Magaziine')
            ->databaseNotifications()
            ->defaultThemeMode(ThemeMode::Dark)
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => AdminNavigation::build($builder))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.partials.panel-theme'))
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('partials.demo.banner'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('partials.demo.login-accounts'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.partials.locale-switcher'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.partials.apartment-switcher'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('partials.live'))
            ->userMenuItems([
                Action::make('site-settings')
                    ->label(__('Sozlamalar va profil rasmi'))
                    ->icon('heroicon-o-paint-brush')
                    ->url('/settings'),
                Action::make('partner-panel')
                    ->label(__('Hamkor paneli'))
                    ->icon('heroicon-o-building-storefront')
                    ->url('/partner')
                    ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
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
            ->middleware([SetLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

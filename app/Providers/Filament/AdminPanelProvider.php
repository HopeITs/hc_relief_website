<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use CraftForge\FilamentLanguageSwitcher\FilamentLanguageSwitcherPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Rmsramos\Activitylog\ActivitylogPlugin;

class AdminPanelProvider extends PanelProvider
{
    /** HC brand red ramp — 500 & 600 are the exact brand red #C2151C. */
    private const BRAND_RED = [
        50 => '#fdf2f2',
        100 => '#fce4e4',
        200 => '#f9c9cb',
        300 => '#f2a5a8',
        400 => '#e5666b',
        500 => '#c2151c',
        600 => '#c2151c',
        700 => '#a01218',
        800 => '#7e1014',
        900 => '#630f12',
        950 => '#38080a',
    ];

    /** HC neutral gray ramp derived from the brand gray tokens (#2F3033 … #E2E4E8). */
    private const BRAND_GRAY = [
        50 => '#f6f7f8',
        100 => '#eceef0',
        200 => '#e2e4e8',
        300 => '#c9ccd1',
        400 => '#a9adb4',
        500 => '#8a8d94',
        600 => '#70737a',
        700 => '#575a60',
        800 => '#43454b',
        900 => '#2f3033',
        950 => '#2f3033',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(EditProfile::class)
            ->passwordReset()
            ->unsavedChangesAlerts()
            ->spa()
            ->darkMode(false)
            ->colors([
                'primary' => self::BRAND_RED,
                'danger' => self::BRAND_RED,
                'gray' => self::BRAND_GRAY,
                'success' => self::BRAND_GRAY,
                'warning' => self::BRAND_GRAY,
                'info' => self::BRAND_GRAY,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.hc-brand')->render(),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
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
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup(fn (): string => __('filament.navigation.users_management')),
                ActivitylogPlugin::make()
                    ->label(fn (): string => __('filament.plugins.activity_log.label'))
                    ->pluralLabel(fn (): string => __('filament.plugins.activity_log.plural_label'))
                    ->navigationIcon('heroicon-o-clock')
                    ->navigationGroup(fn (): string => __('filament.navigation.users_management'))
                    ->authorize(fn (): bool => Gate::check('ViewAny:Activity')),
                FilamentLanguageSwitcherPlugin::make()
                    ->locales([
                        ['code' => 'en', 'name' => 'English', 'flag' => 'us'],
                        ['code' => 'ar', 'name' => 'Arabic', 'flag' => 'sy'],
                    ])->showFlags(false),
            ]);
    }
}

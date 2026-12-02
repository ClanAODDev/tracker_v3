<?php

namespace App\Providers\Filament;

use Filament\Contracts\Plugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use Flashadvocate\FilamentReactions\FilamentReactionsPlugin;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Kirschbaum\Commentions\CommentionsPlugin;

abstract class BasePanelProvider extends PanelProvider
{
    /**
     * @param  list<Plugin>  $plugins
     */
    protected function configurePanel(
        Panel $panel,
        string $id,
        string $path,
        string $brandName,
        string $favicon,
        string $primaryColor,
        string $directory,
        array $plugins = [],
    ): Panel {
        return $panel
            ->id($id)
            ->path($path)
            ->brandName($brandName)
            ->favicon(asset($favicon))
            ->colors([
                'primary' => $primaryColor,
            ])
            ->plugin(CommentionsPlugin::make())
            ->plugin(FilamentReactionsPlugin::make())
            ->plugins($plugins)
            ->discoverResources(in: app_path("Filament/{$directory}/Resources"), for: "App\\Filament\\{$directory}\\Resources")
            ->discoverPages(in: app_path("Filament/{$directory}/Pages"), for: "App\\Filament\\{$directory}\\Pages")
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path("Filament/{$directory}/Widgets"), for: "App\\Filament\\{$directory}\\Widgets")
            ->widgets([
                AccountWidget::class,
            ])
            ->navigationItems([
                NavigationItem::make('Back to Tracker')
                    ->url('/')
                    ->icon('heroicon-o-arrow-long-left'),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

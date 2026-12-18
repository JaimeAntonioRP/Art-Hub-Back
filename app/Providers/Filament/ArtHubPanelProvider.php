<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsureBuyerEmailIsVerified;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Panel único (/panel) para todos los roles. Lo que cada usuario ve en el menú, el
 * escritorio y cada ficha lo deciden los permisos de su rol (App\Support\Permisos),
 * que el administrador edita en «Roles». Reemplaza a los paneles /admin, /artista
 * y /mi-cuenta, que ahora redirigen aquí (routes/web.php).
 */
class ArtHubPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('panel')
            ->path('panel')
            ->tap(fn (Panel $panel) => ArtHubBranding::apply($panel, 'Panel'))
            // Rutas para confirmar el correo; quién debe confirmarlo lo decide EnsureBuyerEmailIsVerified.
            ->emailVerification(isRequired: false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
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
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureBuyerEmailIsVerified::class,
            ]);
    }
}

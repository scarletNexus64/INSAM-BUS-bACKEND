<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\CarteSupervision;
use App\Filament\Widgets\RegulationFlotte;
use App\Filament\Widgets\StatistiquesFlotte;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Incrémenter à chaque modification des assets de public/css et public/js :
     * la valeur sert de cache-buster côté navigateur.
     */
    private const VERSION_ASSETS = '6';

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('INSAM BUS')
            // Le logo remplace le nom textuel dans la barre latérale et sur l'écran
            // de connexion ; brandName reste le repli et sert de texte alternatif.
            ->brandLogo(asset('logo.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('logo.png'))
            ->colors([
                'primary' => Color::Blue,
            ])
            ->font('Inter')
            // Assets servis depuis public/, sans étape de build. Ils sont déclarés
            // ici plutôt que poussés depuis une vue : un widget chargé en différé
            // ne voit pas ses @push('scripts') atteindre la page.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => implode('', [
                    // Démarcation de la barre latérale + adaptations tablette/téléphone.
                    '<link rel="stylesheet" href="'
                        .asset('css/insam-admin.css').'?v='.self::VERSION_ASSETS.'">',
                    // Carte de supervision (Leaflet auto-hébergé).
                    // Filament pose déjà la balise viewport : ne pas la dupliquer.
                    '<link rel="stylesheet" href="'.asset('vendor/leaflet/leaflet.css').'">',
                ]),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_BEFORE,
                fn (): string => '<script src="'.asset('vendor/leaflet/leaflet.js').'"></script>'
                    .'<script src="'.asset('js/insam-carte.js').'?v='.self::VERSION_ASSETS.'"></script>',
            )
            // Le back-office est verrouille en theme clair.
            ->darkMode(false)
            // L'ordre suit le parcours d'exploitation : superviser, réguler, payer, paramétrer.
            // Les icônes restent portées par les ressources : Filament interdit les deux à la fois.
            ->navigationGroups([
                NavigationGroup::make('Exploitation'),
                NavigationGroup::make('Flotte'),
                NavigationGroup::make('Réseau'),
                NavigationGroup::make('Finances'),
                NavigationGroup::make('Paramètres')
                    ->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                StatistiquesFlotte::class,
                RegulationFlotte::class,
                CarteSupervision::class,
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

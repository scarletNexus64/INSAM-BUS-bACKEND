<?php

namespace App\Filament\Widgets;

use App\Enums\StatutAbonnement;
use App\Enums\StatutBus;
use App\Enums\StatutPanne;
use App\Enums\StatutTournee;
use App\Models\Abonnement;
use App\Models\Bus;
use App\Models\Panne;
use App\Models\Tournee;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Indicateurs de supervision temps reel de la journee (3.5). */
class StatistiquesFlotte extends BaseWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    // La supervision doit rester fraiche sans intervention de l'operateur.
    protected static ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $busEnService = Bus::where('statut', StatutBus::EnService)->count();
        $busTotal = Bus::where('actif', true)->count();

        $tourneesDuJour = Tournee::whereDate('created_at', today());
        $toursTermines = (clone $tourneesDuJour)->where('statut', StatutTournee::Termine)->count();
        $toursEnCours = (clone $tourneesDuJour)
            ->whereIn('statut', [StatutTournee::EnAttente, StatutTournee::Embarquement, StatutTournee::EnTransit])
            ->count();

        $etudiantsTransportes = (int) (clone $tourneesDuJour)
            ->where('statut', StatutTournee::Termine)
            ->sum('effectif_embarque');

        $pannesOuvertes = Panne::whereIn('statut', [
            StatutPanne::Declaree,
            StatutPanne::PriseEnCharge,
        ])->count();

        $anomalies = (clone $tourneesDuJour)->where('anomalie_duree', true)->count();

        $recettes = (int) Abonnement::where('statut', StatutAbonnement::Actif)
            ->whereDate('paye_le', today())
            ->sum('montant_paye_fcfa');

        return [
            Stat::make('Bus en circulation', "{$busEnService} / {$busTotal}")
                ->description($busEnService > 0 ? 'Flotte active' : 'Aucun bus en service')
                ->descriptionIcon('heroicon-m-truck')
                ->color($busEnService > 0 ? 'success' : 'gray'),

            Stat::make('Tours du jour', (string) $toursTermines)
                ->description("{$toursEnCours} en cours")
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color('info'),

            Stat::make('Étudiants transportés', number_format($etudiantsTransportes, 0, ',', ' '))
                ->description('Effectif embarqué aujourd’hui')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('success'),

            Stat::make('Pannes ouvertes', (string) $pannesOuvertes)
                ->description($pannesOuvertes > 0 ? 'Intervention requise' : 'Aucun incident')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($pannesOuvertes > 0 ? 'danger' : 'success'),

            Stat::make('Anomalies à arbitrer', (string) $anomalies)
                ->description('Tours hors cohérence temporelle')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color($anomalies > 0 ? 'warning' : 'success'),

            Stat::make('Recettes du jour', number_format($recettes, 0, ',', ' ').' FCFA')
                ->description('Abonnements encaissés')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ];
    }
}

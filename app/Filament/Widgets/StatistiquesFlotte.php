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
use Filament\Support\Enums\IconPosition;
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
            // L'icone en tete identifie l'indicateur d'un coup d'oeil ; la couleur
            // porte l'etat d'exploitation (voir le rail lateral, insam-admin.css).
            Stat::make('Bus en circulation', "{$busEnService} / {$busTotal}")
                ->icon('heroicon-o-truck')
                ->description($busEnService > 0 ? 'Flotte active' : 'Aucun bus en service')
                ->descriptionIcon('heroicon-m-signal', IconPosition::Before)
                ->color($busEnService > 0 ? 'success' : 'gray'),

            Stat::make('Tours du jour', (string) $toursTermines)
                ->icon('heroicon-o-arrow-path-rounded-square')
                ->description("{$toursEnCours} en cours")
                ->descriptionIcon('heroicon-m-arrow-path', IconPosition::Before)
                ->color('info'),

            Stat::make('Étudiants transportés', number_format($etudiantsTransportes, 0, ',', ' '))
                ->icon('heroicon-o-user-group')
                ->description('Embarqués aujourd’hui')
                ->descriptionIcon('heroicon-m-check-circle', IconPosition::Before)
                ->color('success'),

            Stat::make('Pannes ouvertes', (string) $pannesOuvertes)
                ->icon('heroicon-o-wrench-screwdriver')
                ->description($pannesOuvertes > 0 ? 'Intervention requise' : 'Aucun incident')
                ->descriptionIcon(
                    $pannesOuvertes > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle',
                    IconPosition::Before,
                )
                ->color($pannesOuvertes > 0 ? 'danger' : 'success'),

            Stat::make('Anomalies à arbitrer', (string) $anomalies)
                ->icon('heroicon-o-shield-exclamation')
                ->description($anomalies > 0 ? 'Tours hors cohérence horaire' : 'Tous les tours cohérents')
                ->descriptionIcon(
                    $anomalies > 0 ? 'heroicon-m-shield-exclamation' : 'heroicon-m-check-circle',
                    IconPosition::Before,
                )
                ->color($anomalies > 0 ? 'warning' : 'success'),

            Stat::make('Recettes du jour', number_format($recettes, 0, ',', ' ').' FCFA')
                ->icon('heroicon-o-banknotes')
                ->description('Abonnements encaissés')
                ->descriptionIcon('heroicon-m-banknotes', IconPosition::Before)
                ->color($recettes > 0 ? 'success' : 'gray'),
        ];
    }
}

<?php

namespace App\Filament\Widgets;

use App\Enums\StatutBus;
use App\Enums\StatutTournee;
use App\Models\Arret;
use App\Models\Bus;
use Filament\Widgets\Widget;

/**
 * Carte generale de la flotte en circulation (3.5) : position des bus,
 * statut de leur tour courant et taux d'occupation.
 */
class CarteSupervision extends Widget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static string $view = 'filament.widgets.carte-supervision';

    protected static ?string $pollingInterval = '20s';

    /** Bus disposant d'une position connue, avec le contexte de leur tour en cours. */
    public function getBus(): array
    {
        return Bus::query()
            ->where('actif', true)
            ->with(['dernierePosition', 'affectations' => fn ($q) => $q
                ->whereDate('date_service', today())
                ->with(['ligne', 'chauffeur.user', 'tournees' => fn ($t) => $t
                    ->whereIn('statut', [
                        StatutTournee::EnAttente,
                        StatutTournee::Embarquement,
                        StatutTournee::EnTransit,
                    ])
                    ->with('arret')]),
            ])
            ->get()
            ->filter(fn (Bus $bus) => $bus->dernierePosition !== null)
            ->map(function (Bus $bus) {
                $affectation = $bus->affectations->first();
                $tournee = $affectation?->tournees->first();
                $position = $bus->dernierePosition;

                return [
                    'id' => $bus->id,
                    'immatriculation' => $bus->immatriculation,
                    'statut' => $bus->statut->libelle(),
                    'couleur' => match ($bus->statut) {
                        StatutBus::EnService => '#2563eb',
                        StatutBus::EnPanne => '#dc2626',
                        StatutBus::Maintenance => '#d97706',
                        default => '#16a34a',
                    },
                    'latitude' => $position->latitude,
                    'longitude' => $position->longitude,
                    'vitesse' => $position->vitesse_kmh,
                    'releve_le' => $position->releve_le?->diffForHumans(),
                    'ligne' => $affectation?->ligne?->nom,
                    'chauffeur' => $affectation?->chauffeur?->user?->nom_complet,
                    'tour' => $tournee ? "Tour {$tournee->numero_tour} — {$tournee->statut->libelle()}" : null,
                    'effectif' => $tournee?->effectif_embarque,
                    'occupation' => $tournee?->tauxOccupation(),
                ];
            })
            ->values()
            ->all();
    }

    /** Arrets du reseau, affiches en repere avec leur zone de validation. */
    public function getArrets(): array
    {
        return Arret::query()
            ->where('actif', true)
            ->with('ligne')
            ->get()
            ->map(fn (Arret $a) => [
                'nom' => $a->nom,
                'ligne' => $a->ligne?->nom,
                'latitude' => $a->latitude,
                'longitude' => $a->longitude,
                'rayon' => $a->rayon_validation_metres,
                'est_campus' => $a->est_campus,
            ])
            ->values()
            ->all();
    }

    /** Centre initial de la carte : le campus, sinon le premier arret connu. */
    public function getCentre(): array
    {
        $campus = Arret::where('est_campus', true)->first() ?? Arret::first();

        return [
            'latitude' => $campus?->latitude ?? 12.3686,
            'longitude' => $campus?->longitude ?? -1.5275,
        ];
    }
}

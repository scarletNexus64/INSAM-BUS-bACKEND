<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutTournee;
use App\Http\Controllers\Controller;
use App\Http\Resources\LigneResource;
use App\Http\Resources\TourneeResource;
use App\Models\Ligne;
use App\Services\GeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Espace etudiant : consultation des lignes et suivi du bus en direct (section 3.1).
 */
class SuiviController extends Controller
{
    public function __construct(private readonly GeoService $geo) {}

    /** Catalogue des lignes et de leurs points de ramassage, pour le choix a l'inscription. */
    public function lignes(): JsonResponse
    {
        $lignes = Ligne::where('actif', true)
            ->with(['arrets' => fn ($q) => $q->where('actif', true)])
            ->get();

        return response()->json(['data' => LigneResource::collection($lignes)]);
    }

    /**
     * Position du bus desservant la ligne de l'etudiant et estimation
     * de l'heure d'arrivee a son arret.
     */
    public function monBus(Request $request): JsonResponse
    {
        $etudiant = $request->user()->etudiant
            ?? abort(403, 'Votre compte n’est pas rattaché à un profil étudiant.');

        if (! $etudiant->ligne_id) {
            return response()->json([
                'message' => 'Aucune ligne de ramassage n’est associée à votre profil.',
                'tournee' => null,
            ]);
        }

        // Tour actif du jour sur la ligne de l'etudiant.
        $tournee = \App\Models\Tournee::query()
            ->whereHas('affectation', fn ($q) => $q
                ->where('ligne_id', $etudiant->ligne_id)
                ->whereDate('date_service', today()))
            ->whereIn('statut', [StatutTournee::EnAttente, StatutTournee::Embarquement, StatutTournee::EnTransit])
            ->with(['affectation.bus.dernierePosition', 'affectation.ligne', 'arret'])
            ->latest('id')
            ->first();

        if (! $tournee) {
            return response()->json([
                'message' => 'Aucun bus n’est actuellement en circulation sur votre ligne.',
                'tournee' => null,
            ]);
        }

        $position = $tournee->affectation->bus->dernierePosition;
        $arret = $etudiant->arret;
        $estimation = null;

        // Estimation simple : distance restante rapportee a une vitesse moyenne urbaine.
        if ($position && $arret) {
            $distance = $this->geo->distanceArret($arret, $position->latitude, $position->longitude);
            $vitesse = max(($position->vitesse_kmh ?: 25), 10);
            $minutes = (int) ceil($distance / 1000 / $vitesse * 60);

            $estimation = [
                'distance_metres' => (int) round($distance),
                'minutes_estimees' => $minutes,
                'heure_estimee' => now()->addMinutes($minutes)->toIso8601String(),
            ];
        }

        return response()->json([
            'tournee' => new TourneeResource($tournee),
            'position' => $position ? [
                'latitude' => $position->latitude,
                'longitude' => $position->longitude,
                'vitesse_kmh' => $position->vitesse_kmh,
                'releve_le' => $position->releve_le?->toIso8601String(),
            ] : null,
            'estimation_arrivee' => $estimation,
            'canal_temps_reel' => "bus.{$tournee->affectation->bus_id}",
        ]);
    }

    /** Historique des trajets effectues par l'etudiant. */
    public function mesTrajets(Request $request): JsonResponse
    {
        $etudiant = $request->user()->etudiant
            ?? abort(403, 'Votre compte n’est pas rattaché à un profil étudiant.');

        $trajets = $etudiant->trajets()
            ->with('tournee.arret', 'tournee.affectation.ligne')
            ->latest('embarque_le')
            ->paginate(20);

        return response()->json($trajets);
    }
}

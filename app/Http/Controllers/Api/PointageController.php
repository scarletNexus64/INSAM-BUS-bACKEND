<?php

namespace App\Http\Controllers\Api;

use App\Enums\SensParcours;
use App\Enums\StatutTournee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EffectifRequest;
use App\Http\Requests\Api\PointageRequest;
use App\Http\Requests\Api\PositionRequest;
use App\Http\Resources\AffectationResource;
use App\Http\Resources\TourneeResource;
use App\Models\Tournee;
use App\Services\NotificationService;
use App\Services\PointageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Espace chauffeur : cycle de pointage des tours (section 3.2).
 */
class PointageController extends Controller
{
    public function __construct(
        private readonly PointageService $pointages,
        private readonly NotificationService $notifications,
    ) {}

    /** Affectation du jour du chauffeur connecte, avec le tour en cours s'il existe. */
    public function serviceDuJour(Request $request): JsonResponse
    {
        $chauffeur = $this->chauffeur($request);

        $affectation = $chauffeur->affectations()
            ->whereDate('date_service', today())
            ->with(['bus', 'ligne.parcours.etapes.lieu'])
            ->first();

        if (! $affectation) {
            return response()->json([
                'message' => 'Aucun service ne vous est affecté pour aujourd’hui.',
                'affectation' => null,
                'tournee_en_cours' => null,
            ]);
        }

        $enCours = $affectation->tournees()
            ->whereNotIn('statut', [StatutTournee::Termine, StatutTournee::Annule])
            ->with('arret')
            ->first();

        return response()->json([
            'affectation' => new AffectationResource($affectation),
            'tours_realises' => $affectation->toursValides(),
            'tours_prevus' => $affectation->tours_prevus,
            'tournee_en_cours' => $enCours ? new TourneeResource($enCours) : null,
        ]);
    }

    /** Etape 1 : demarrage du service, ouvre un nouveau tour. */
    public function demarrer(PointageRequest $request): JsonResponse
    {
        $chauffeur = $this->chauffeur($request);

        $affectation = $chauffeur->affectations()
            ->whereDate('date_service', today())
            ->with(['bus', 'ligne.parcours.etapes.lieu'])
            ->firstOrFail();

        $sens = $request->validated('sens');

        $tournee = $this->pointages->demarrerService(
            $affectation,
            $request->validated('latitude'),
            $request->validated('longitude'),
            $sens ? SensParcours::from($sens) : null,
        );

        // Les etudiants de l'arret desservi sont prevenus du depart (3.1).
        $this->notifications->notifierDepartBus(
            $tournee->load('affectation.bus', 'lieu', 'parcours.etapes'),
        );

        return response()->json([
            'message' => 'Service démarré.',
            'tournee' => new TourneeResource(
                $tournee->load('lieu', 'parcours.etapes.lieu', 'affectation.bus', 'affectation.ligne'),
            ),
        ], 201);
    }

    /** Etape 2 : arrivee au point de ramassage. */
    public function arriverAuPoint(PointageRequest $request, Tournee $tournee): JsonResponse
    {
        $this->autoriser($request, $tournee);

        $tournee = $this->pointages->arriverAuPoint(
            $tournee,
            $request->validated('latitude'),
            $request->validated('longitude'),
        );

        return response()->json([
            'message' => 'Arrivée au point enregistrée.',
            'tournee' => new TourneeResource($tournee->load('arret', 'affectation.bus')),
        ]);
    }

    /** Etape 3 : saisie de l'effectif reel embarque. */
    public function saisirEffectif(EffectifRequest $request, Tournee $tournee): JsonResponse
    {
        $this->autoriser($request, $tournee);

        $tournee = $this->pointages->saisirEffectif(
            $tournee,
            $request->validated('effectif'),
            $request->validated('latitude'),
            $request->validated('longitude'),
        );

        return response()->json([
            'message' => 'Effectif enregistré.',
            'tournee' => new TourneeResource($tournee->load('arret', 'affectation.bus')),
        ]);
    }

    /** Etape 4 : depart vers le campus. */
    public function partir(PointageRequest $request, Tournee $tournee): JsonResponse
    {
        $this->autoriser($request, $tournee);

        $tournee = $this->pointages->partirVersCampus(
            $tournee,
            $request->validated('latitude'),
            $request->validated('longitude'),
        );

        return response()->json([
            'message' => 'Départ enregistré, bus en transit.',
            'tournee' => new TourneeResource($tournee->load('arret', 'affectation.bus')),
        ]);
    }

    /** Etape 5 : arrivee au campus, cloture du tour. */
    public function terminer(PointageRequest $request, Tournee $tournee): JsonResponse
    {
        $this->autoriser($request, $tournee);

        $tournee = $this->pointages->terminerTour(
            $tournee,
            $request->validated('latitude'),
            $request->validated('longitude'),
        );

        return response()->json([
            'message' => 'Tour terminé.',
            'tournee' => new TourneeResource($tournee->load('arret', 'affectation.bus')),
        ]);
    }

    /** Remontee periodique de la position GPS pendant le trajet. */
    public function remonterPosition(PositionRequest $request, Tournee $tournee): JsonResponse
    {
        $this->autoriser($request, $tournee);

        $this->pointages->remonterPosition(
            $tournee,
            $request->validated('latitude'),
            $request->validated('longitude'),
            $request->validated('vitesse_kmh'),
            $request->validated('cap_degres'),
        );

        return response()->json(['message' => 'Position enregistrée.'], 202);
    }

    private function chauffeur(Request $request)
    {
        return $request->user()->chauffeur
            ?? abort(403, 'Votre compte n’est pas rattaché à un profil chauffeur.');
    }

    /** Un chauffeur ne peut pointer que ses propres tours. */
    private function autoriser(Request $request, Tournee $tournee): void
    {
        $chauffeur = $this->chauffeur($request);

        abort_unless(
            $tournee->affectation->chauffeur_id === $chauffeur->id,
            403,
            'Ce tour ne vous est pas affecté.',
        );
    }
}

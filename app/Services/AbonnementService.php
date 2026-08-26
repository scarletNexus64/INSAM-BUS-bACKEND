<?php

namespace App\Services;

use App\Enums\StatutAbonnement;
use App\Models\Abonnement;
use App\Models\Etudiant;
use App\Models\Tarif;
use App\Models\Tournee;
use App\Models\Trajet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Abonnements et tarification incitative (section 3.1).
 * Ticket unitaire, ou pass semaine lundi-vendredi a tarif preferentiel.
 */
class AbonnementService
{
    public const TICKET_UNITAIRE = 'ticket_unitaire';
    public const PASS_SEMAINE = 'pass_semaine';

    /** Souscrit un abonnement ; la periode de validite decoule du tarif choisi. */
    public function souscrire(
        Etudiant $etudiant,
        Tarif $tarif,
        ?CarbonImmutable $debut = null,
        ?string $moyenPaiement = null,
        ?string $reference = null,
    ): Abonnement {
        $debut ??= CarbonImmutable::today();

        // Un pass semaine demarre toujours au lundi de la semaine visee (lundi -> vendredi).
        if ($tarif->code === self::PASS_SEMAINE) {
            $debut = $debut->startOfWeek(CarbonImmutable::MONDAY);
            $fin = $debut->addDays(4);
        } else {
            $fin = $debut->addDays(max(0, $tarif->jours_couverts - 1));
        }

        $chevauchement = $etudiant->abonnements()
            ->whereIn('statut', [StatutAbonnement::Actif, StatutAbonnement::EnAttente])
            ->whereDate('date_fin', '>=', $debut->toDateString())
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->exists();

        if ($chevauchement) {
            throw new RuntimeException('Un abonnement couvre déjà cette période.');
        }

        return Abonnement::create([
            'etudiant_id' => $etudiant->id,
            'tarif_id' => $tarif->id,
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin->toDateString(),
            'montant_paye_fcfa' => $tarif->montant_fcfa * $tarif->jours_couverts,
            'trajets_restants' => $tarif->trajetsTotal(),
            'statut' => StatutAbonnement::EnAttente,
            'moyen_paiement' => $moyenPaiement,
            'reference_paiement' => $reference,
        ]);
    }

    /** Confirme le paiement et active l'abonnement. */
    public function confirmerPaiement(Abonnement $abonnement, ?string $reference = null): Abonnement
    {
        if ($abonnement->statut !== StatutAbonnement::EnAttente) {
            throw new RuntimeException('Cet abonnement n’est plus en attente de paiement.');
        }

        $abonnement->update([
            'statut' => StatutAbonnement::Actif,
            'reference_paiement' => $reference ?? $abonnement->reference_paiement,
            'paye_le' => now(),
        ]);

        return $abonnement->refresh();
    }

    /**
     * Enregistre l'embarquement d'un etudiant sur un tour et decompte un trajet.
     * Sert de contrepartie individuelle a l'effectif saisi par le chauffeur.
     */
    public function enregistrerEmbarquement(Etudiant $etudiant, Tournee $tournee): Trajet
    {
        $abonnement = $etudiant->abonnementActif();

        if (! $abonnement || ! $abonnement->estUtilisable()) {
            throw new RuntimeException('Aucun abonnement valide pour effectuer ce trajet.');
        }

        return DB::transaction(function () use ($etudiant, $tournee, $abonnement) {
            $trajet = Trajet::firstOrCreate(
                ['etudiant_id' => $etudiant->id, 'tournee_id' => $tournee->id],
                ['abonnement_id' => $abonnement->id, 'embarque_le' => now()],
            );

            if ($trajet->wasRecentlyCreated && $abonnement->trajets_restants !== null) {
                $abonnement->decrement('trajets_restants');
            }

            return $trajet;
        });
    }

    /** Bascule en "expire" les abonnements dont la date de fin est depassee. */
    public function expirerAbonnementsEchus(): int
    {
        return Abonnement::where('statut', StatutAbonnement::Actif)
            ->whereDate('date_fin', '<', today())
            ->update(['statut' => StatutAbonnement::Expire]);
    }
}

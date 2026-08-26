<?php

namespace App\Services;

use App\Enums\RoleUtilisateur;
use App\Enums\StatutAbonnement;
use App\Events\AlerteDiffusee;
use App\Jobs\EnvoyerPush;
use App\Models\Etudiant;
use App\Models\MissionSecours;
use App\Models\NotificationApp;
use App\Models\Panne;
use App\Models\Tournee;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Notifications d'information (3.1) et alertes de supervision (3.5).
 */
class NotificationService
{
    /** Previent les etudiants desservis que leur bus vient de quitter le depot. */
    public function notifierDepartBus(Tournee $tournee): void
    {
        $destination = $tournee->parcours?->lieuTerminus()?->nom
            ?? $tournee->lieu?->nom
            ?? 'sa destination';

        $this->envoyer(
            $this->etudiantsDesservis($tournee),
            'depart_bus',
            'Votre bus est en route',
            "Le bus {$tournee->affectation->bus->immatriculation} vient de partir vers « {$destination} ».",
            ['tournee_id' => $tournee->id, 'bus_id' => $tournee->affectation->bus_id],
        );
    }

    /** Previent les etudiants d'un retard ou d'un changement de vehicule. */
    public function notifierRetardOuChangement(Tournee $tournee, string $message): void
    {
        $this->envoyer(
            $this->etudiantsDesservis($tournee),
            'retard',
            'Information sur votre trajet',
            $message,
            ['tournee_id' => $tournee->id],
        );
    }

    /**
     * Etudiants concernes par un tour.
     *
     * Le parcours dessert plusieurs lieux : tous ceux qui y montent sont
     * prevenus, pas seulement ceux du premier arret.
     *
     * Seuls les porteurs d'un pass valide et non epuise sont alertes : une
     * information de trajet n'a de sens que pour qui peut monter a bord.
     */
    private function etudiantsDesservis(Tournee $tournee): Collection
    {
        $lieux = $tournee->parcours
            ? $tournee->parcours->etapes()->pluck('lieu_id')
            : collect([$tournee->lieu_id])->filter();

        if ($lieux->isEmpty()) {
            return collect();
        }

        return Etudiant::whereIn('lieu_ramassage_id', $lieux)
            ->whereHas('abonnements', fn ($q) => $q
                ->where('statut', StatutAbonnement::Actif)
                ->whereDate('date_debut', '<=', today())
                ->whereDate('date_fin', '>=', today())
                // Un forfait de jours ne compte pas les trajets : trajets_restants
                // vaut null et le pass reste valide jusqu'a sa date de fin.
                ->where(fn ($q) => $q
                    ->whereNull('trajets_restants')
                    ->orWhere('trajets_restants', '>', 0)))
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter();
    }

    /** Remonte une panne aux gestionnaires de flotte. */
    public function alerterGestionnairesPanne(Panne $panne): void
    {
        $gestionnaires = User::whereIn('role', [RoleUtilisateur::Gestionnaire, RoleUtilisateur::Admin])
            ->where('actif', true)
            ->get();

        $this->envoyer(
            $gestionnaires,
            'panne',
            'Panne déclarée',
            "Le bus {$panne->bus->immatriculation} est en panne"
                .($panne->passagers_immobilises ? " avec {$panne->passagers_immobilises} passagers immobilisés." : '.'),
            ['panne_id' => $panne->id, 'bus_id' => $panne->bus_id],
        );
    }

    /** Notifie le chauffeur retenu pour une mission de secours. */
    public function notifierMissionSecours(MissionSecours $mission): void
    {
        $user = $mission->chauffeur->user;

        if (! $user) {
            return;
        }

        $this->envoyer(
            collect([$user]),
            'mission_secours',
            'Mission de secours assignée',
            "Une mission de secours vous est affectée pour le bus {$mission->panne->bus->immatriculation}.",
            ['mission_id' => $mission->id, 'panne_id' => $mission->panne_id],
        );
    }

    /** @param Collection<int, User> $destinataires */
    private function envoyer(Collection $destinataires, string $type, string $titre, string $message, array $donnees = []): void
    {
        foreach ($destinataires as $user) {
            $notification = NotificationApp::create([
                'user_id' => $user->id,
                'type' => $type,
                'titre' => $titre,
                'message' => $message,
                'donnees' => $donnees,
            ]);

            AlerteDiffusee::dispatch($notification);

            // Le temps reel via Reverb ne touche que les applications
            // ouvertes ; le push FCM atteint aussi celles qui dorment.
            EnvoyerPush::dispatch($notification->id);
        }
    }
}

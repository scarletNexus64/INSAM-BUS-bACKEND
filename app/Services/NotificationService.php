<?php

namespace App\Services;

use App\Enums\RoleUtilisateur;
use App\Events\AlerteDiffusee;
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
    /** Previent les etudiants d'un arret que leur bus vient de quitter le depot. */
    public function notifierDepartBus(Tournee $tournee): void
    {
        $etudiants = Etudiant::where('arret_id', $tournee->arret_id)
            ->with('user')
            ->get();

        $this->envoyer(
            $etudiants->pluck('user')->filter(),
            'depart_bus',
            'Votre bus est en route',
            "Le bus {$tournee->affectation->bus->immatriculation} vient de partir vers « {$tournee->arret->nom} ».",
            ['tournee_id' => $tournee->id, 'bus_id' => $tournee->affectation->bus_id],
        );
    }

    /** Previent les etudiants d'un retard ou d'un changement de vehicule. */
    public function notifierRetardOuChangement(Tournee $tournee, string $message): void
    {
        $etudiants = Etudiant::where('arret_id', $tournee->arret_id)
            ->with('user')
            ->get();

        $this->envoyer(
            $etudiants->pluck('user')->filter(),
            'retard',
            'Information sur votre trajet',
            $message,
            ['tournee_id' => $tournee->id],
        );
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
        }
    }
}

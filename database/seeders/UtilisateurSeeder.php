<?php

namespace Database\Seeders;

use App\Enums\RoleUtilisateur;
use App\Enums\TypeLieu;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\Lieu;
use App\Models\Ligne;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Comptes de demarrage : administrateur, gestionnaire, chauffeurs et etudiants de demonstration. */
class UtilisateurSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['telephone' => '+22670000001'],
            [
                'nom' => 'Administrateur',
                'prenom' => 'INSAM',
                'email' => 'admin@insam.bf',
                'password' => 'password',
                'role' => RoleUtilisateur::Admin,
                'actif' => true,
            ],
        );

        User::updateOrCreate(
            ['telephone' => '+22670000002'],
            [
                'nom' => 'Gestionnaire',
                'prenom' => 'Flotte',
                'email' => 'flotte@insam.bf',
                'password' => 'password',
                'role' => RoleUtilisateur::Gestionnaire,
                'actif' => true,
            ],
        );

        $this->comptesDeDemonstration();

        // Un bus et un chauffeur par ligne, pour disposer d'un jeu d'essai coherent.
        foreach (Ligne::all()->values() as $index => $ligne) {
            $rang = $index + 1;

            $bus = Bus::updateOrCreate(
                ['immatriculation' => sprintf('BF-%04d-INS', 1000 + $rang)],
                ['modele' => 'Toyota Coaster', 'capacite' => 30, 'statut' => 'disponible', 'actif' => true],
            );

            $userChauffeur = User::updateOrCreate(
                ['telephone' => sprintf('+2267010%04d', $rang)],
                [
                    'nom' => "Chauffeur {$rang}",
                    'prenom' => 'INSAM',
                    // Ouvre l'application ; le mot de passe ne sert qu'au
                    // back-office, ou les chauffeurs n'entrent pas.
                    'pin' => '1234',
                    'role' => RoleUtilisateur::Chauffeur,
                    'actif' => true,
                ],
            );

            Chauffeur::updateOrCreate(
                ['user_id' => $userChauffeur->id],
                [
                    'matricule' => sprintf('CH-%03d', $rang),
                    'numero_permis' => sprintf('PB-%06d', 100000 + $rang),
                    'disponible_secours' => true,
                ],
            );

            // Le point de ramassage vient du parcours aller de la ligne.
            $lieuRamassage = $ligne->parcoursAller()?->lieuDepart();

            for ($i = 1; $i <= 3; $i++) {
                $userEtudiant = User::updateOrCreate(
                    ['telephone' => sprintf('+2267020%02d%02d', $rang, $i)],
                    [
                        'nom' => "Etudiant {$rang}-{$i}",
                        'prenom' => 'INSAM',
                        // L'adresse identifie le compte dans l'application.
                        'email' => sprintf('etudiant%d-%d@insam.bf', $rang, $i),
                        'pin' => '1234',
                        'role' => RoleUtilisateur::Etudiant,
                        'actif' => true,
                    ],
                );

                Etudiant::updateOrCreate(
                    ['user_id' => $userEtudiant->id],
                    [
                        'matricule_insam' => sprintf('INS-%02d%03d', $rang, $i),
                        'lieu_ramassage_id' => $lieuRamassage?->id,
                    ],
                );
            }

            unset($bus);
        }
    }

    /**
     * Comptes utilises par les applications mobiles pendant la recette.
     *
     * L'etudiant se connecte par code envoye a son adresse, sans mot de
     * passe ; le chauffeur, cree ici comme il le serait au back-office,
     * garde le sien.
     */
    private function comptesDeDemonstration(): void
    {
        // Point de ramassage du compte de recette, choisi parmi ceux
        // reellement desservis.
        $lieuRamassage = Lieu::where('type', TypeLieu::Ramassage)
            ->where('actif', true)
            ->whereHas('etapes.parcours', fn ($q) => $q->where('actif', true))
            ->orderBy('nom')
            ->first();

        $etudiant = User::updateOrCreate(
            ['email' => 'etudiant@insam.edu'],
            [
                'nom' => 'Boussa',
                'prenom' => 'Steve',
                'telephone' => '+237690123456',
                'pin' => '1234',
                'role' => RoleUtilisateur::Etudiant,
                'actif' => true,
            ],
        );

        Etudiant::updateOrCreate(
            ['user_id' => $etudiant->id],
            [
                'matricule_insam' => '24A0157',
                'lieu_ramassage_id' => $lieuRamassage?->id,
            ],
        );

        $chauffeur = User::updateOrCreate(
            ['email' => 'chauffeur@insam.edu'],
            [
                'nom' => 'Mbarga',
                'prenom' => 'Paul',
                'telephone' => '+237677889900',
                'pin' => '1234',
                'role' => RoleUtilisateur::Chauffeur,
                'actif' => true,
            ],
        );

        Chauffeur::updateOrCreate(
            ['user_id' => $chauffeur->id],
            [
                'matricule' => 'CH-100',
                'numero_permis' => 'PB-900100',
                'disponible_secours' => true,
            ],
        );
    }
}

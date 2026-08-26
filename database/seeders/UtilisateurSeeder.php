<?php

namespace Database\Seeders;

use App\Enums\RoleUtilisateur;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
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
                    'password' => 'password',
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

            $arret = $ligne->arrets()->where('est_campus', false)->first();

            for ($i = 1; $i <= 3; $i++) {
                $userEtudiant = User::updateOrCreate(
                    ['telephone' => sprintf('+2267020%02d%02d', $rang, $i)],
                    [
                        'nom' => "Etudiant {$rang}-{$i}",
                        'prenom' => 'INSAM',
                        'password' => 'password',
                        'role' => RoleUtilisateur::Etudiant,
                        'actif' => true,
                    ],
                );

                Etudiant::updateOrCreate(
                    ['user_id' => $userEtudiant->id],
                    [
                        'matricule_insam' => sprintf('INS-%02d%03d', $rang, $i),
                        'ligne_id' => $ligne->id,
                        'arret_id' => $arret?->id,
                    ],
                );
            }

            unset($bus);
        }
    }
}

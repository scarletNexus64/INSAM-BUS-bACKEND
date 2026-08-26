<?php

namespace Database\Seeders;

use App\Models\Ligne;
use Illuminate\Database\Seeder;

/**
 * Lignes de ramassage citees dans le cahier des charges.
 * Les coordonnees sont indicatives et doivent etre relevees sur le terrain.
 */
class LigneSeeder extends Seeder
{
    public function run(): void
    {
        // Coordonnees approximatives du campus INSAM, a ajuster au releve reel.
        $campus = ['latitude' => 12.3686, 'longitude' => -1.5275];

        $lignes = [
            ['code' => 'L1', 'nom' => 'Entrée de ville', 'latitude' => 12.3900, 'longitude' => -1.5600],
            ['code' => 'L2', 'nom' => 'Kango', 'latitude' => 12.3450, 'longitude' => -1.5100],
            ['code' => 'L3', 'nom' => 'Tougan', 'latitude' => 12.4050, 'longitude' => -1.4950],
            ['code' => 'L4', 'nom' => 'Mairie', 'latitude' => 12.3700, 'longitude' => -1.5450],
        ];

        foreach ($lignes as $donnees) {
            $ligne = Ligne::updateOrCreate(
                ['code' => $donnees['code']],
                [
                    'nom' => $donnees['nom'],
                    'description' => "Ligne de ramassage « {$donnees['nom']} » vers le campus INSAM.",
                    'duree_trajet_minutes' => 30,
                    'tours_prevus_par_jour' => 4,
                    'actif' => true,
                ],
            );

            $ligne->arrets()->updateOrCreate(
                ['ordre' => 1],
                [
                    'nom' => $donnees['nom'],
                    'latitude' => $donnees['latitude'],
                    'longitude' => $donnees['longitude'],
                    'rayon_validation_metres' => 150,
                    'est_campus' => false,
                    'actif' => true,
                ],
            );

            $ligne->arrets()->updateOrCreate(
                ['ordre' => 2],
                [
                    'nom' => 'Campus INSAM',
                    'latitude' => $campus['latitude'],
                    'longitude' => $campus['longitude'],
                    'rayon_validation_metres' => 200,
                    'est_campus' => true,
                    'actif' => true,
                ],
            );
        }
    }
}

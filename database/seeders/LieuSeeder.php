<?php

namespace Database\Seeders;

use App\Enums\TypeLieu;
use App\Models\Lieu;
use Illuminate\Database\Seeder;

/**
 * Lieux desservis par le réseau INSAM BUS.
 *
 * Les campus sont ceux relevés sur le terrain. Les points de ramassage
 * couvrent les quartiers de Bafoussam d'où viennent les étudiants ; leurs
 * coordonnées restent à affiner au relevé réel.
 */
class LieuSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->campus() as $donnees) {
            $this->creer($donnees, TypeLieu::Campus);
        }

        foreach ($this->pointsDeRamassage() as $donnees) {
            $this->creer($donnees, TypeLieu::Ramassage);
        }
    }

    private function creer(array $donnees, TypeLieu $type): void
    {
        Lieu::updateOrCreate(
            ['nom' => $donnees['nom']],
            [
                'adresse' => $donnees['adresse'],
                'type' => $type,
                'latitude' => $donnees['latitude'],
                'longitude' => $donnees['longitude'],
                'rayon_validation_metres' => $donnees['rayon'],
                'actif' => true,
            ],
        );
    }

    /** Campus INSAM, coordonnées relevées sur place. */
    private function campus(): array
    {
        return [
            [
                'nom' => 'Campus A',
                'adresse' => 'Tandja en face de congelcam',
                'latitude' => 5.468655,
                'longitude' => 10.421566,
                'rayon' => 100,
            ],
            [
                'nom' => 'Campus B',
                'adresse' => "En face l'antenne camtel tamdja",
                'latitude' => 5.468599,
                'longitude' => 10.420536,
                'rayon' => 150,
            ],
            [
                'nom' => 'Campus C',
                'adresse' => 'Camoco',
                'latitude' => 5.474259,
                'longitude' => 10.449708,
                'rayon' => 200,
            ],
            [
                'nom' => 'Campus D',
                'adresse' => "Derrière l'hôtel des finances de Bafoussam",
                'latitude' => 5.469432,
                'longitude' => 10.417314,
                'rayon' => 200,
            ],
            [
                'nom' => 'Campus E',
                'adresse' => 'Entrée école normale après Afriland First Bank',
                'latitude' => 5.490674,
                'longitude' => 10.403427,
                'rayon' => 200,
            ],
            [
                'nom' => 'Campus Macambou',
                'adresse' => 'Rue du commissariat',
                'latitude' => 5.474009,
                'longitude' => 10.437244,
                'rayon' => 200,
            ],
            [
                'nom' => 'Campus Mbouda',
                'adresse' => "Devant l'hôtel de ville de Mbouda",
                'latitude' => 5.634730,
                'longitude' => 10.249040,
                'rayon' => 500,
            ],
            [
                'nom' => 'Estuaire Service',
                'adresse' => "Avant l'immeuble de la Paie Tandja",
                'latitude' => 5.470567,
                'longitude' => 10.419595,
                'rayon' => 200,
            ],
            [
                'nom' => 'Estuaire Services Douala',
                'adresse' => 'Douala NDOG-BONG',
                'latitude' => 4.057968,
                'longitude' => 9.747886,
                'rayon' => 200,
            ],
        ];
    }

    /**
     * Points de ramassage de départ.
     *
     * Ce sont des quartiers de Bafoussam : coordonnées indicatives, à
     * corriger depuis le back-office une fois relevées sur le terrain.
     */
    private function pointsDeRamassage(): array
    {
        return [
            [
                'nom' => 'Marché A',
                'adresse' => 'Face à l’entrée principale du marché A',
                'latitude' => 5.477100,
                'longitude' => 10.417800,
                'rayon' => 150,
            ],
            [
                'nom' => 'Carrefour Total Akwa',
                'adresse' => 'Station Total, carrefour Akwa',
                'latitude' => 5.480200,
                'longitude' => 10.424500,
                'rayon' => 150,
            ],
            [
                'nom' => 'Tamdja',
                'adresse' => 'Carrefour Tamdja, arrêt taxis',
                'latitude' => 5.469800,
                'longitude' => 10.422400,
                'rayon' => 150,
            ],
            [
                'nom' => 'Kamkop',
                'adresse' => 'Carrefour Kamkop',
                'latitude' => 5.494300,
                'longitude' => 10.428900,
                'rayon' => 150,
            ],
            [
                'nom' => 'Djeleng',
                'adresse' => 'Carrefour Djeleng, face à la pharmacie',
                'latitude' => 5.466200,
                'longitude' => 10.406700,
                'rayon' => 150,
            ],
            [
                'nom' => 'Banengo',
                'adresse' => 'Rond-point Banengo',
                'latitude' => 5.487900,
                'longitude' => 10.412300,
                'rayon' => 150,
            ],
            [
                'nom' => 'Famla',
                'adresse' => 'Carrefour Famla',
                'latitude' => 5.462400,
                'longitude' => 10.429800,
                'rayon' => 150,
            ],
            [
                'nom' => 'Ndiangdam',
                'adresse' => 'Arrêt Ndiangdam',
                'latitude' => 5.501200,
                'longitude' => 10.419600,
                'rayon' => 150,
            ],
        ];
    }
}

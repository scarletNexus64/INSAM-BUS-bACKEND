<?php

namespace Database\Seeders;

use App\Enums\SensParcours;
use App\Models\Lieu;
use App\Models\Ligne;
use App\Models\Parcours;
use Illuminate\Database\Seeder;

/**
 * Lignes de ramassage et leurs deux parcours.
 *
 * Le matin, le bus enchaîne les points de ramassage puis dépose au campus.
 * Le soir, il repart du campus pour redéposer aux mêmes points, dans
 * l'ordre inverse — l'administration peut ensuite ajuster chaque parcours
 * indépendamment depuis le back-office.
 */
class LigneSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->lignes() as $donnees) {
            $ligne = Ligne::updateOrCreate(
                ['code' => $donnees['code']],
                [
                    'nom' => $donnees['nom'],
                    'description' => $donnees['description'],
                    'duree_trajet_minutes' => $donnees['duree'],
                    'tours_prevus_par_jour' => $donnees['tours'],
                    'actif' => true,
                ],
            );

            $this->composerParcours(
                $ligne,
                SensParcours::Aller,
                [...$donnees['ramassages'], $donnees['campus']],
                $donnees['depart_matin'],
                $donnees['duree'],
            );

            // Le soir, le campus devient le point de départ.
            $this->composerParcours(
                $ligne,
                SensParcours::Retour,
                [$donnees['campus'], ...array_reverse($donnees['ramassages'])],
                $donnees['depart_soir'],
                $donnees['duree'],
            );
        }
    }

    /**
     * Ordonne les lieux d'un parcours.
     *
     * Les étapes sont reconstruites à chaque passage : le seeder décrit
     * un état cible, pas un incrément.
     */
    private function composerParcours(
        Ligne $ligne,
        SensParcours $sens,
        array $nomsLieux,
        string $heureDepart,
        int $duree,
    ): void {
        $parcours = Parcours::updateOrCreate(
            ['ligne_id' => $ligne->id, 'sens' => $sens],
            [
                'libelle' => "{$ligne->nom} — {$sens->libelleCourt()}",
                'heure_depart' => $heureDepart,
                'duree_reference_minutes' => $duree,
                'actif' => true,
            ],
        );

        $parcours->etapes()->delete();

        $dernier = count($nomsLieux) - 1;
        $ecart = $dernier > 0 ? (int) round($duree / $dernier) : 0;

        foreach ($nomsLieux as $index => $nom) {
            $lieu = Lieu::where('nom', $nom)->first();

            if (! $lieu) {
                continue;
            }

            $parcours->etapes()->create([
                'lieu_id' => $lieu->id,
                'ordre' => $index + 1,
                'est_terminus' => $index === $dernier,
                'minutes_depuis_depart' => $ecart * $index,
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function lignes(): array
    {
        return [
            [
                'code' => 'L1',
                'nom' => 'Tamdja — Campus A',
                'description' => 'Dessert Tamdja et le marché A vers le Campus A.',
                'campus' => 'Campus A',
                'ramassages' => ['Marché A', 'Tamdja'],
                'duree' => 25,
                'tours' => 4,
                'depart_matin' => '06:30',
                'depart_soir' => '17:30',
            ],
            [
                'code' => 'L2',
                'nom' => 'Kamkop — Campus B',
                'description' => 'Dessert Kamkop et Banengo vers le Campus B.',
                'campus' => 'Campus B',
                'ramassages' => ['Kamkop', 'Banengo'],
                'duree' => 30,
                'tours' => 4,
                'depart_matin' => '06:15',
                'depart_soir' => '17:30',
            ],
            [
                'code' => 'L3',
                'nom' => 'Djeleng — Campus C',
                'description' => 'Dessert Djeleng et Famla vers le Campus C.',
                'campus' => 'Campus C',
                'ramassages' => ['Djeleng', 'Famla'],
                'duree' => 35,
                'tours' => 3,
                'depart_matin' => '06:20',
                'depart_soir' => '17:45',
            ],
            [
                'code' => 'L4',
                'nom' => 'Ndiangdam — Campus E',
                'description' => 'Dessert Ndiangdam et le carrefour Total Akwa vers le Campus E.',
                'campus' => 'Campus E',
                'ramassages' => ['Ndiangdam', 'Carrefour Total Akwa'],
                'duree' => 30,
                'tours' => 3,
                'depart_matin' => '06:00',
                'depart_soir' => '17:30',
            ],
            [
                'code' => 'L5',
                'nom' => 'Macambou — Campus D',
                'description' => 'Dessert le marché A et Tamdja vers le Campus D, via Macambou.',
                'campus' => 'Campus D',
                'ramassages' => ['Marché A', 'Djeleng'],
                'duree' => 25,
                'tours' => 3,
                'depart_matin' => '06:40',
                'depart_soir' => '17:40',
            ],
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Tarif;
use Illuminate\Database\Seeder;

/** Grille tarifaire de reference du cahier des charges (3.1). */
class TarifSeeder extends Seeder
{
    public function run(): void
    {
        $tarifs = [
            [
                'code' => 'ticket_unitaire',
                'libelle' => 'Ticket au trajet unitaire',
                'montant_fcfa' => 500,
                'jours_couverts' => 1,
                'trajets_par_jour' => 1,
            ],
            [
                'code' => 'pass_semaine',
                'libelle' => 'Pass Semaine (lundi – vendredi)',
                'montant_fcfa' => 400,   // tarif preferentiel par jour
                'jours_couverts' => 5,
                'trajets_par_jour' => 2,
            ],
        ];

        foreach ($tarifs as $tarif) {
            Tarif::updateOrCreate(['code' => $tarif['code']], $tarif + ['actif' => true]);
        }
    }
}

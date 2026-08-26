<?php

namespace Database\Seeders;

use App\Models\BaremePrime;
use Illuminate\Database\Seeder;

/** Bareme des primes chauffeurs du cahier des charges (3.3). */
class BaremePrimeSeeder extends Seeder
{
    public function run(): void
    {
        $baremes = [
            [
                'code' => 'prime_tour',
                'libelle' => 'Prime par tour validé',
                'montant_fcfa' => 500,
                'periodicite' => 'par_tour',
                'conditions' => 'Créditée à la clôture d’un tour sans anomalie de durée.',
            ],
            [
                'code' => 'prime_secours',
                'libelle' => 'Prime de secours / dépannage',
                'montant_fcfa' => 2000,
                'periodicite' => 'par_intervention',
                'conditions' => 'Exige la confirmation conjointe de la panne et de la prise en charge des passagers.',
            ],
            [
                'code' => 'prime_assiduite',
                'libelle' => 'Prime d’assiduité journalière',
                'montant_fcfa' => 500,
                'periodicite' => 'par_jour',
                'conditions' => 'Attribuée si 100 % des tours prévus dans la journée sont réalisés.',
            ],
            [
                'code' => 'bonus_regularite',
                'libelle' => 'Bonus mensuel de régularité',
                'montant_fcfa' => 10000,
                'periodicite' => 'par_mois',
                'conditions' => 'Aucun tour manqué injustifié et ponctualité exemplaire sur le mois.',
            ],
        ];

        foreach ($baremes as $bareme) {
            BaremePrime::updateOrCreate(['code' => $bareme['code']], $bareme + ['actif' => true]);
        }
    }
}

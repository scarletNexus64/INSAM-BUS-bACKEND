<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TarifSeeder::class,
            BaremePrimeSeeder::class,
            // Les lieux precedent les lignes : un parcours les ordonne.
            LieuSeeder::class,
            LigneSeeder::class,
            UtilisateurSeeder::class,
            // Les affectations viennent en dernier : elles s'appuient sur les
            // chauffeurs, les bus et les lignes crees plus haut.
            AffectationSeeder::class,
        ]);
    }
}

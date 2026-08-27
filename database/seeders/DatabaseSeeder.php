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
        ]);

        // Les affectations du jour ne font PAS partie du socle : elles
        // occupent un bus a la date du jour, et chaque test qui cree la
        // sienne buterait sur la contrainte d'unicite (bus, date).
        //
        // Elles se posent a part, pour un environnement de demonstration :
        //     php artisan db:seed --class=AffectationSeeder
        //
        // `server.sh --fresh` s'en charge apres la reinitialisation.
    }
}

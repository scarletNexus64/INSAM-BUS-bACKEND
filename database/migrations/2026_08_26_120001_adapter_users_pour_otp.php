<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aligne la table users sur le parcours mobile.
     *
     * L'etudiant se connecte par email + code a usage unique : il n'a ni
     * mot de passe, ni telephone tant qu'il n'a pas complete son profil.
     * Les chauffeurs et le back-office conservent leur mot de passe.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Le telephone est demande apres la verification du code, a
            // l'etape de completion du profil.
            $table->string('telephone', 20)->nullable()->change();

            // Un compte etudiant n'a pas de mot de passe du tout.
            $table->string('password')->nullable()->change();

            // Le nom est renseigne a la completion du profil, pas a la
            // premiere connexion ou seule l'adresse est connue.
            $table->string('nom')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telephone', 20)->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
            $table->string('nom')->nullable(false)->change();
        });
    }
};

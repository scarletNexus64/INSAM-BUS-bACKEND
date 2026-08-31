<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PIN a quatre chiffres de l'etudiant.
 *
 * Le code a usage unique ne sert plus qu'a prouver l'adresse : a
 * l'inscription, puis a debloquer un PIN oublie. La connexion courante se
 * fait ensuite par email + PIN, sans passer par la boite mail.
 *
 * Le PIN est hache comme un mot de passe : quatre chiffres se cassent en
 * force brute une fois la base lue, le hachage ne dispense donc pas de
 * limiter les essais cote API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pin')->nullable()->after('password');

            // Les essais infructueux consecutifs, et la date jusqu'a
            // laquelle la saisie reste fermee.
            $table->unsignedTinyInteger('pin_essais')->default(0)->after('pin');
            $table->timestamp('pin_bloque_jusqu_a')->nullable()->after('pin_essais');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pin', 'pin_essais', 'pin_bloque_jusqu_a']);
        });
    }
};

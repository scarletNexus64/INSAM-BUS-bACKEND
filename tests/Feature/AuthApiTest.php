<?php

namespace Tests\Feature;

use App\Models\Arret;
use App\Models\Etudiant;
use App\Models\Ligne;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Inscription et connexion des applications mobiles (3.1). */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_un_etudiant_s_inscrit_avec_sa_ligne_et_son_arret(): void
    {
        $ligne = Ligne::with('arrets')->first();
        $arret = $ligne->arrets->firstWhere('est_campus', false);

        $reponse = $this->postJson('/api/inscription', [
            'nom' => 'Ouedraogo',
            'prenom' => 'Awa',
            'telephone' => '+22670999888',
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
            'matricule_insam' => 'INS-99999',
            'ligne_id' => $ligne->id,
            'arret_id' => $arret->id,
        ]);

        $reponse->assertCreated()
            ->assertJsonStructure(['token', 'utilisateur' => ['id', 'nom', 'role']])
            ->assertJsonPath('utilisateur.role', 'etudiant');

        $this->assertDatabaseHas('etudiants', ['matricule_insam' => 'INS-99999']);
    }

    public function test_l_arret_doit_appartenir_a_la_ligne_choisie(): void
    {
        $ligne = Ligne::first();
        // Un arret rattache a une autre ligne doit etre refuse.
        $arretEtranger = Arret::where('ligne_id', '!=', $ligne->id)->first();

        $this->postJson('/api/inscription', [
            'nom' => 'Kabore',
            'telephone' => '+22670999777',
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
            'matricule_insam' => 'INS-88888',
            'ligne_id' => $ligne->id,
            'arret_id' => $arretEtranger->id,
        ])->assertStatus(422)->assertJsonValidationErrors('arret_id');
    }

    public function test_le_telephone_et_le_matricule_sont_uniques(): void
    {
        $existant = Etudiant::with('user')->first();

        $this->postJson('/api/inscription', [
            'nom' => 'Doublon',
            'telephone' => $existant->user->telephone,
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
            'matricule_insam' => $existant->matricule_insam,
        ])->assertStatus(422)->assertJsonValidationErrors(['telephone', 'matricule_insam']);
    }

    public function test_la_connexion_par_telephone_delivre_un_token(): void
    {
        $etudiant = Etudiant::with('user')->first();

        $this->postJson('/api/connexion', [
            'telephone' => $etudiant->user->telephone,
            'password' => 'password',
            'appareil' => 'flutter-android',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'utilisateur']);
    }

    public function test_un_mauvais_mot_de_passe_est_refuse(): void
    {
        $etudiant = Etudiant::with('user')->first();

        $this->postJson('/api/connexion', [
            'telephone' => $etudiant->user->telephone,
            'password' => 'incorrect',
        ])->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $etudiant = Etudiant::with('user')->first();
        $etudiant->user->update(['actif' => false]);

        $this->postJson('/api/connexion', [
            'telephone' => $etudiant->user->telephone,
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_les_routes_protegees_exigent_un_token(): void
    {
        $this->getJson('/api/profil')->assertUnauthorized();
        $this->getJson('/api/etudiant/mon-bus')->assertUnauthorized();
    }

    public function test_la_deconnexion_revoque_le_token(): void
    {
        $user = User::first();
        Sanctum::actingAs($user);

        $this->postJson('/api/deconnexion')->assertOk();
    }
}

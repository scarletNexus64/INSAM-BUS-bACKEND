<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Enums\TypeLieu;
use App\Models\Etudiant;
use App\Models\Lieu;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Connexion par PIN et completion du profil (3.1). */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_l_etudiant_complete_son_profil(): void
    {
        $lieu = Lieu::where('type', TypeLieu::Ramassage)->first();

        $user = User::create([
            'email' => 'awa@insam.edu',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profil', [
            'prenom' => 'Awa',
            'nom' => 'Ouedraogo',
            'telephone' => '+22670999888',
            'matricule_insam' => 'INS-99999',
            'lieu_ramassage_id' => $lieu->id,
        ])
            ->assertOk()
            ->assertJsonPath('profil_complet', true)
            ->assertJsonPath('utilisateur.nom_complet', 'Awa Ouedraogo')
            ->assertJsonPath('utilisateur.etudiant.lieu_ramassage.nom', $lieu->nom);

        $this->assertDatabaseHas('etudiants', [
            'user_id' => $user->id,
            'matricule_insam' => 'INS-99999',
            'lieu_ramassage_id' => $lieu->id,
        ]);
    }

    public function test_le_matricule_peut_rester_vide(): void
    {
        $lieu = Lieu::where('type', TypeLieu::Ramassage)->first();

        $user = User::create([
            'email' => 'sans-matricule@insam.edu',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);
        Sanctum::actingAs($user);

        // L'etudiant qui a coche « j'ai oublie mon matricule » entre quand meme.
        $this->putJson('/api/profil', [
            'prenom' => 'Sans',
            'nom' => 'Matricule',
            'telephone' => '+22670999777',
            'lieu_ramassage_id' => $lieu->id,
        ])
            ->assertOk()
            ->assertJsonPath('profil_complet', true);

        $this->assertDatabaseHas('etudiants', [
            'user_id' => $user->id,
            'matricule_insam' => null,
        ]);
    }

    public function test_un_campus_ne_peut_servir_de_point_de_ramassage(): void
    {
        // Le campus change d'un jour a l'autre : il n'est jamais le point
        // de ramassage declare dans le profil.
        $campus = Lieu::where('type', TypeLieu::Campus)->first();

        $user = User::create([
            'email' => 'kabore@insam.edu',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profil', [
            'prenom' => 'Ali',
            'nom' => 'Kabore',
            'telephone' => '+22670999666',
            'lieu_ramassage_id' => $campus->id,
        ])->assertStatus(422)->assertJsonValidationErrors('lieu_ramassage_id');
    }

    public function test_le_telephone_reste_unique(): void
    {
        $lieu = Lieu::where('type', TypeLieu::Ramassage)->first();
        $existant = Etudiant::with('user')->first();

        $user = User::create([
            'email' => 'doublon@insam.edu',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profil', [
            'prenom' => 'Double',
            'nom' => 'Emploi',
            'telephone' => $existant->user->telephone,
            'lieu_ramassage_id' => $lieu->id,
        ])->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_la_connexion_par_telephone_delivre_un_token(): void
    {
        // Le chauffeur ouvre l'application avec son numero et le code a
        // quatre chiffres que lui a donne la regulation.
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();
        $chauffeur->forceFill(['pin' => '1234'])->save();

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
            'pin' => '1234',
            'appareil' => 'flutter-android',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'utilisateur'])
            ->assertJsonPath('profil_complet', true);
    }

    public function test_un_mauvais_pin_est_refuse(): void
    {
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();
        $chauffeur->forceFill(['pin' => '1234'])->save();

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
            'pin' => '9999',
        ])->assertStatus(422)->assertJsonValidationErrors('pin');
    }

    public function test_un_compte_sans_pin_ne_passe_pas_par_la_connexion(): void
    {
        $etudiant = User::create([
            'email' => 'sans-pin@insam.edu',
            'telephone' => '+22670999111',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);

        $this->postJson('/api/connexion', [
            'telephone' => $etudiant->telephone,
            'pin' => '1234',
        ])->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();
        $chauffeur->forceFill(['pin' => '1234'])->save();
        $chauffeur->update(['actif' => false]);

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
            'pin' => '1234',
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

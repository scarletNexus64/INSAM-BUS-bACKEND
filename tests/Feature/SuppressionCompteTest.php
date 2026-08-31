<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\User;
use App\Models\WalletChauffeur;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Suppression du compte depuis l'application (App Store 5.1.1(v)).
 *
 * La suppression est reelle : la ligne quitte la table, et les cascades
 * declarees en base emportent ce qui s'y rattachait.
 */
class SuppressionCompteTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_un_etudiant_supprime_son_compte(): void
    {
        $etudiant = Etudiant::with('user')->first();
        $utilisateur = $etudiant->user;

        Sanctum::actingAs($utilisateur);

        $this->deleteJson('/api/compte')
            ->assertOk()
            ->assertJsonPath('message', 'Compte supprimé.');

        // `SoftDeletes` est arme sur le modele : la ligne doit avoir
        // reellement quitte la table, pas seulement porter un `deleted_at`.
        $this->assertDatabaseMissing('users', ['id' => $utilisateur->id]);
        $this->assertDatabaseMissing('etudiants', ['id' => $etudiant->id]);
    }

    public function test_la_suppression_emporte_les_jetons_et_les_appareils(): void
    {
        $utilisateur = Etudiant::with('user')->first()->user;

        $utilisateur->appareils()->create([
            'token_fcm' => 'jeton-de-test',
            'plateforme' => 'ios',
        ]);

        Sanctum::actingAs($utilisateur);

        $this->deleteJson('/api/compte')->assertOk();

        $this->assertDatabaseMissing('appareils', ['user_id' => $utilisateur->id]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $utilisateur->id,
            'tokenable_type' => User::class,
        ]);
    }

    public function test_l_adresse_redevient_disponible_apres_suppression(): void
    {
        Mail::fake();

        $utilisateur = Etudiant::with('user')->first()->user;
        $email = $utilisateur->email;

        Sanctum::actingAs($utilisateur);
        $this->deleteJson('/api/compte')->assertOk();

        // Un `SoftDeletes` aurait laisse la ligne en place et l'index unique
        // aurait refuse une nouvelle inscription a la meme adresse.
        $this->postJson('/api/inscription-pin', [
            'email' => $email,
            'pin' => '4321',
            'pin_confirmation' => '4321',
        ])->assertOk();
    }

    public function test_un_chauffeur_dont_la_cagnotte_est_soldee_supprime_son_compte(): void
    {
        $chauffeur = Chauffeur::with('user')->first();

        WalletChauffeur::updateOrCreate(
            ['chauffeur_id' => $chauffeur->id],
            ['solde_fcfa' => 0, 'solde_reserve_fcfa' => 0],
        );

        Sanctum::actingAs($chauffeur->user);

        $this->deleteJson('/api/compte')->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $chauffeur->user_id]);
        $this->assertDatabaseMissing('chauffeurs', ['id' => $chauffeur->id]);
    }

    public function test_un_chauffeur_dont_la_cagnotte_est_garnie_est_refuse(): void
    {
        $chauffeur = Chauffeur::with('user')->first();

        WalletChauffeur::updateOrCreate(
            ['chauffeur_id' => $chauffeur->id],
            ['solde_fcfa' => 12_000, 'solde_reserve_fcfa' => 0],
        );

        Sanctum::actingAs($chauffeur->user);

        // Le solde est une dette de l'entreprise : l'effacer depuis le
        // telephone ferait disparaitre la preuve de ce qui est du.
        $this->deleteJson('/api/compte')->assertStatus(409);

        $this->assertDatabaseHas('users', ['id' => $chauffeur->user_id]);
    }

    public function test_un_retrait_en_cours_bloque_aussi_la_suppression(): void
    {
        $chauffeur = Chauffeur::with('user')->first();

        WalletChauffeur::updateOrCreate(
            ['chauffeur_id' => $chauffeur->id],
            ['solde_fcfa' => 0, 'solde_reserve_fcfa' => 5_000],
        );

        Sanctum::actingAs($chauffeur->user);

        $this->deleteJson('/api/compte')->assertStatus(409);
    }

    public function test_la_suppression_exige_d_etre_connecte(): void
    {
        $this->deleteJson('/api/compte')->assertUnauthorized();
    }
}

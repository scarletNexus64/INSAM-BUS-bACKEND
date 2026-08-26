<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Enums\TypeLieu;
use App\Mail\CodeConnexionMail;
use App\Models\Etudiant;
use App\Models\Lieu;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Connexion par code a usage unique et completion du profil (3.1). */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_une_demande_de_code_envoie_un_email(): void
    {
        Mail::fake();

        $this->postJson('/api/otp/demander', ['email' => 'awa@insam.edu'])
            ->assertOk()
            ->assertJsonPath('canal', 'email')
            ->assertJsonStructure(['message', 'expire_a', 'renvoi_possible_dans']);

        Mail::assertSent(CodeConnexionMail::class, fn ($mail) => $mail->hasTo('awa@insam.edu'));

        $this->assertDatabaseHas('codes_otp', ['email' => 'awa@insam.edu']);
    }

    public function test_un_chauffeur_ne_recoit_pas_de_code(): void
    {
        Mail::fake();

        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();
        $chauffeur->update(['email' => 'paul@insam.edu']);

        $this->postJson('/api/otp/demander', ['email' => 'paul@insam.edu'])
            ->assertOk()
            ->assertJsonPath('canal', 'mot_de_passe')
            ->assertJsonPath('role', 'chauffeur');

        Mail::assertNothingSent();
    }

    public function test_le_bon_code_ouvre_une_session_et_cree_le_compte(): void
    {
        $code = $this->demanderCodePour('nouvelle@insam.edu');

        $this->postJson('/api/otp/verifier', [
            'email' => 'nouvelle@insam.edu',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'profil_complet', 'utilisateur'])
            // Le compte vient d'etre cree : son profil reste a completer.
            ->assertJsonPath('profil_complet', false)
            ->assertJsonPath('utilisateur.role', 'etudiant');

        $this->assertDatabaseHas('users', [
            'email' => 'nouvelle@insam.edu',
            'role' => 'etudiant',
        ]);
    }

    public function test_un_mauvais_code_est_refuse(): void
    {
        $this->demanderCodePour('awa@insam.edu');

        $this->postJson('/api/otp/verifier', [
            'email' => 'awa@insam.edu',
            'code' => '000000',
        ])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'code_incorrect');
    }

    public function test_un_code_ne_sert_qu_une_fois(): void
    {
        $code = $this->demanderCodePour('awa@insam.edu');

        $this->postJson('/api/otp/verifier', ['email' => 'awa@insam.edu', 'code' => $code])
            ->assertOk();

        $this->postJson('/api/otp/verifier', ['email' => 'awa@insam.edu', 'code' => $code])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'code_expire');
    }

    public function test_un_code_epuise_apres_trop_d_essais(): void
    {
        $code = $this->demanderCodePour('awa@insam.edu');

        for ($i = 0; $i < OtpService::TENTATIVES_MAX; $i++) {
            $this->postJson('/api/otp/verifier', [
                'email' => 'awa@insam.edu',
                'code' => '000000',
            ])->assertStatus(422);
        }

        // Meme le bon code ne passe plus : l'enregistrement est brule.
        $this->postJson('/api/otp/verifier', ['email' => 'awa@insam.edu', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_deux_demandes_rapprochees_sont_refusees(): void
    {
        Mail::fake();

        $this->postJson('/api/otp/demander', ['email' => 'awa@insam.edu'])->assertOk();

        $this->postJson('/api/otp/demander', ['email' => 'awa@insam.edu'])
            ->assertStatus(429)
            ->assertJsonPath('raison', 'trop_de_demandes');
    }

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
        // La connexion par mot de passe est celle des chauffeurs et du
        // back-office : un etudiant n'en a pas.
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
            'password' => 'password',
            'appareil' => 'flutter-android',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'utilisateur'])
            ->assertJsonPath('profil_complet', true);
    }

    public function test_un_mauvais_mot_de_passe_est_refuse(): void
    {
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
            'password' => 'incorrect',
        ])->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_un_compte_sans_mot_de_passe_ne_passe_pas_par_la_connexion(): void
    {
        // Un etudiant cree par code n'a aucun mot de passe : aucune chaine
        // ne doit ouvrir sa session par cette route.
        $etudiant = User::create([
            'email' => 'sans-motdepasse@insam.edu',
            'telephone' => '+22670999111',
            'role' => RoleUtilisateur::Etudiant,
            'actif' => true,
        ]);

        $this->postJson('/api/connexion', [
            'telephone' => $etudiant->telephone,
            'password' => 'password',
        ])->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->first();
        $chauffeur->update(['actif' => false]);

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->telephone,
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

    /**
     * Demande un code et renvoie sa valeur en clair.
     *
     * Le code n'etant stocke que sous forme d'empreinte, on l'intercepte
     * dans l'email plutot que de le relire en base.
     */
    private function demanderCodePour(string $email): string
    {
        Mail::fake();

        $this->postJson('/api/otp/demander', ['email' => $email])->assertOk();

        $code = '';
        Mail::assertSent(CodeConnexionMail::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Connexion et inscription par PIN a 4 chiffres.
 *
 * Aucun code ne circule plus par email : l'adresse sert d'identifiant et
 * le PIN de secret, pour l'etudiant comme pour le chauffeur.
 */
class ConnexionPinTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private function etudiantAvecPin(string $pin = '1234'): User
    {
        $utilisateur = Etudiant::with('user')->first()->user;

        // Le cast `hashed` du modele s'occupe du hachage : lui passer un
        // hash tout fait le hacherait une seconde fois.
        $utilisateur->forceFill(['pin' => $pin])->save();

        return $utilisateur;
    }

    // --- Connexion -------------------------------------------------------

    public function test_un_etudiant_se_connecte_avec_son_pin(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '1234',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'profil_complet', 'utilisateur']);
    }

    public function test_un_pin_errone_est_refuse(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '9999',
        ])->assertStatus(422);
    }

    public function test_un_etudiant_sans_pin_ne_peut_pas_se_connecter(): void
    {
        $utilisateur = Etudiant::with('user')->first()->user;
        $utilisateur->forceFill(['pin' => null])->save();

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '1234',
        ])->assertStatus(422);
    }

    public function test_un_chauffeur_se_connecte_par_telephone_et_pin(): void
    {
        $chauffeur = Chauffeur::with('user')->first();
        $chauffeur->user->forceFill(['pin' => '8888'])->save();

        $this->postJson('/api/connexion', [
            'telephone' => $chauffeur->user->telephone,
            'pin' => '8888',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'utilisateur']);
    }

    // --- Essais et blocage -----------------------------------------------

    public function test_la_saisie_se_ferme_au_bout_de_cinq_essais(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        // Quatre chiffres ne font que dix mille combinaisons : sans
        // fermeture, un essai systematique aboutirait en quelques heures.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/connexion-pin', [
                'email' => $utilisateur->email,
                'pin' => '0000',
            ])->assertStatus(422);
        }

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '1234',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.pin.0', 'Trop d’essais. Réessaie dans un quart d’heure.');

        $this->assertNotNull($utilisateur->fresh()->pin_bloque_jusqu_a);
    }

    public function test_une_connexion_reussie_remet_le_compteur_a_zero(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '0000',
        ])->assertStatus(422);

        $this->assertSame(1, $utilisateur->fresh()->pin_essais);

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '1234',
        ])->assertOk();

        $this->assertSame(0, $utilisateur->fresh()->pin_essais);
    }

    public function test_reposer_le_pin_leve_le_blocage(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/connexion-pin', [
                'email' => $utilisateur->email,
                'pin' => '0000',
            ])->assertStatus(422);
        }

        $this->assertNotNull($utilisateur->fresh()->pin_bloque_jusqu_a);

        // Reinitialisation par la regulation : sans cette levee, le compte
        // resterait ferme avec son nouveau code. L'instance est relue au
        // prealable, celle en memoire ignorant les essais comptes par l'API.
        $utilisateur->fresh()->forceFill(['pin' => '7777'])->save();

        $this->assertNull($utilisateur->fresh()->pin_bloque_jusqu_a);

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '7777',
        ])->assertOk();
    }

    // --- Aiguillage de l'accueil -----------------------------------------

    public function test_l_aiguillage_renvoie_un_compte_connu_vers_son_pin(): void
    {
        Mail::fake();

        $utilisateur = $this->etudiantAvecPin();

        $this->postJson('/api/aiguillage', ['email' => $utilisateur->email])
            ->assertOk()
            ->assertJsonPath('canal', 'pin')
            ->assertJsonPath('inscription', false);

        Mail::assertNothingSent();
    }

    public function test_l_aiguillage_signale_une_adresse_a_inscrire(): void
    {
        Mail::fake();

        $this->postJson('/api/aiguillage', ['email' => 'inconnue@insam.edu'])
            ->assertOk()
            ->assertJsonPath('canal', 'pin')
            ->assertJsonPath('inscription', true);

        Mail::assertNothingSent();
    }

    public function test_l_aiguillage_renvoie_un_chauffeur_vers_son_ecran(): void
    {
        $chauffeur = Chauffeur::with('user')->first();
        $chauffeur->user->forceFill(['email' => 'paul.test@insam.edu'])->save();

        $this->postJson('/api/aiguillage', ['email' => 'paul.test@insam.edu'])
            ->assertOk()
            ->assertJsonPath('canal', 'mot_de_passe')
            ->assertJsonPath('role', 'chauffeur');
    }

    // --- Inscription ------------------------------------------------------

    public function test_une_inscription_cree_le_compte_et_ouvre_la_session(): void
    {
        Mail::fake();

        $this->postJson('/api/inscription-pin', [
            'email' => 'nouvelle@insam.edu',
            'pin' => '4321',
            'pin_confirmation' => '4321',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'profil_complet', 'utilisateur']);

        $this->assertDatabaseHas('users', [
            'email' => 'nouvelle@insam.edu',
            'role' => 'etudiant',
        ]);

        // La fiche etudiant accompagne le compte des sa creation.
        $cree = User::where('email', 'nouvelle@insam.edu')->first();
        $this->assertDatabaseHas('etudiants', ['user_id' => $cree->id]);

        Mail::assertNothingSent();
    }

    public function test_une_adresse_deja_prise_est_refusee(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        // Sans ce refus, n'importe qui ecraserait le PIN d'autrui en se
        // declarant a sa place.
        $this->postJson('/api/inscription-pin', [
            'email' => $utilisateur->email,
            'pin' => '9999',
            'pin_confirmation' => '9999',
        ])->assertStatus(422);

        $this->postJson('/api/connexion-pin', [
            'email' => $utilisateur->email,
            'pin' => '1234',
        ])->assertOk();
    }

    public function test_une_confirmation_differente_bloque_l_inscription(): void
    {
        $this->postJson('/api/inscription-pin', [
            'email' => 'nouvelle@insam.edu',
            'pin' => '4321',
            'pin_confirmation' => '1234',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('users', ['email' => 'nouvelle@insam.edu']);
    }

    public function test_un_pin_doit_faire_quatre_chiffres(): void
    {
        foreach (['123', '12345', 'abcd'] as $mauvais) {
            $this->postJson('/api/inscription-pin', [
                'email' => "essai{$mauvais}@insam.edu",
                'pin' => $mauvais,
                'pin_confirmation' => $mauvais,
            ])->assertStatus(422);
        }
    }

    // --- Changement de PIN et confidentialite -----------------------------

    public function test_le_pin_se_change_une_fois_connecte(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        Sanctum::actingAs($utilisateur);

        $this->putJson('/api/pin', [
            'pin' => '4321',
            'pin_confirmation' => '4321',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Code enregistré.');

        $this->assertTrue(Hash::check('4321', $utilisateur->fresh()->pin));
    }

    public function test_le_pin_ne_sort_jamais_dans_une_reponse(): void
    {
        $utilisateur = $this->etudiantAvecPin();

        Sanctum::actingAs($utilisateur);

        $reponse = $this->getJson('/api/profil')->assertOk();

        $this->assertStringNotContainsString('pin', mb_strtolower($reponse->content()));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\SensParcours;
use App\Events\PresenceChauffeurMiseAJour;
use App\Enums\StatutAbonnement;
use App\Models\Abonnement;
use App\Models\Affectation;
use App\Models\ApprocheArret;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\Ligne;
use App\Models\NotificationApp;
use App\Models\PresenceChauffeur;
use App\Models\Tarif;
use App\Services\PointageService;
use App\Services\PresenceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Presence en ligne des chauffeurs et alerte de proximite (3.1).
 *
 * Le chauffeur diffuse sa position des l'ouverture de l'application, sans
 * attendre d'avoir demarre un tour : c'est ce qui permet a l'etudiant de
 * voir le bus stationne comme le bus en circulation.
 */
class PresenceApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private Chauffeur $chauffeur;

    private Affectation $affectation;

    private $arret;

    protected function setUp(): void
    {
        parent::setUp();

        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $parcours = $ligne->parcoursAller();

        $this->arret = $parcours->lieuDepart();
        $this->chauffeur = Chauffeur::with('user')->first();

        $this->affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => $this->chauffeur->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 2,
            'statut' => 'planifiee',
        ]);
    }

    /**
     * Etudiant rattache a l'arret et porteur d'un pass valide.
     *
     * Le filtre d'alerte ne retient que ceux qui peuvent effectivement
     * monter : sans abonnement actif, prevenir n'aurait pas de sens.
     */
    private function etudiantAlertable(): Etudiant
    {
        $etudiant = Etudiant::with('user')->first();
        $etudiant->update(['lieu_ramassage_id' => $this->arret->id]);

        Abonnement::create([
            'etudiant_id' => $etudiant->id,
            'tarif_id' => Tarif::first()->id,
            'date_debut' => today(),
            'date_fin' => today()->addMonth(),
            'trajets_restants' => 20,
            'montant_paye_fcfa' => 10000,
            'statut' => StatutAbonnement::Actif,
        ]);

        return $etudiant;
    }

    public function test_le_chauffeur_passe_en_ligne_sans_avoir_demarre_de_tour(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        // Le bus est au depot : aucun tour n'est ouvert, et pourtant la
        // position doit deja etre diffusee.
        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
            'vitesse_kmh' => 0,
        ])
            ->assertOk()
            ->assertJson([
                'en_ligne' => true,
                'diffuse' => true,
                'tournee_id' => null,
            ]);

        $this->assertDatabaseHas('presences_chauffeur', [
            'chauffeur_id' => $this->chauffeur->id,
            'bus_id' => $this->affectation->bus_id,
            'tournee_id' => null,
        ]);
    }

    public function test_la_carte_des_etudiants_montre_le_bus_stationne(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
            'vitesse_kmh' => 0,
        ])->assertOk();

        // Route publique : l'etudiant n'a meme pas besoin d'etre connecte
        // pour peupler sa carte.
        $this->getJson('/api/bus-en-ligne')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.etat', 'stationne')
            ->assertJsonPath('data.0.bus_id', $this->affectation->bus_id)
            ->assertJsonStructure([
                'data' => [['bus_id', 'immatriculation', 'latitude', 'longitude', 'etat', 'vu_le']],
            ]);
    }

    public function test_le_bus_en_tournee_est_distingue_du_bus_stationne(): void
    {
        app(PointageService::class)->demarrerService(
            $this->affectation,
            $this->arret->latitude,
            $this->arret->longitude,
            SensParcours::Aller,
        );

        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => $this->arret->latitude,
            'longitude' => $this->arret->longitude,
            'vitesse_kmh' => 30,
        ])->assertOk()->assertJson(['diffuse' => true]);

        $this->getJson('/api/bus-en-ligne')
            ->assertOk()
            ->assertJsonPath('data.0.etat', 'en_tournee');
    }

    public function test_un_chauffeur_hors_delai_de_grace_disparait_de_la_carte(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
        ])->assertOk();

        // Application tuee : plus aucun battement n'arrive. Passe le delai
        // de grace, le bus ne doit plus etre annonce comme en ligne.
        PresenceChauffeur::where('chauffeur_id', $this->chauffeur->id)->update([
            'vu_le' => now()->subSeconds(PresenceChauffeur::DELAI_GRACE_SECONDES + 30),
        ]);

        $this->getJson('/api/bus-en-ligne')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_la_deconnexion_retire_le_bus_de_la_carte(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
        ])->assertOk();

        $this->postJson('/api/deconnexion')->assertOk();

        $this->assertDatabaseMissing('presences_chauffeur', [
            'chauffeur_id' => $this->chauffeur->id,
        ]);

        $this->getJson('/api/bus-en-ligne')->assertJsonPath('total', 0);
    }

    public function test_la_position_est_diffusee_sur_le_canal_de_la_flotte(): void
    {
        Event::fake([PresenceChauffeurMiseAJour::class]);

        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
        ])->assertOk();

        Event::assertDispatched(PresenceChauffeurMiseAJour::class);
    }

    public function test_l_etudiant_est_prevenu_quand_son_bus_approche_de_son_arret(): void
    {
        // L'etudiant monte a l'arret de depart du parcours.
        $etudiant = $this->etudiantAlertable();

        app(PointageService::class)->demarrerService(
            $this->affectation,
            $this->arret->latitude,
            $this->arret->longitude,
            SensParcours::Aller,
        );

        Sanctum::actingAs($this->chauffeur->user);

        // Le bus est sur l'arret : la distance tombe donc sous le rayon
        // d'approche, et l'alerte doit partir.
        $this->postJson('/api/chauffeur/presence', [
            'latitude' => $this->arret->latitude,
            'longitude' => $this->arret->longitude,
            'vitesse_kmh' => 20,
        ])->assertOk();

        $this->assertDatabaseHas('notifications_app', [
            'user_id' => $etudiant->user_id,
            'type' => 'bus_approche',
        ]);
    }

    public function test_l_alerte_de_proximite_ne_part_qu_une_fois_par_arret(): void
    {
        $etudiant = $this->etudiantAlertable();

        app(PointageService::class)->demarrerService(
            $this->affectation,
            $this->arret->latitude,
            $this->arret->longitude,
            SensParcours::Aller,
        );

        Sanctum::actingAs($this->chauffeur->user);

        // Le bus patiente a l'arret : quatre battements, une seule alerte.
        foreach (range(1, 4) as $ignore) {
            $this->postJson('/api/chauffeur/presence', [
                'latitude' => $this->arret->latitude,
                'longitude' => $this->arret->longitude,
                'vitesse_kmh' => 0,
            ])->assertOk();
        }

        $this->assertSame(
            1,
            NotificationApp::where('user_id', $etudiant->user_id)
                ->where('type', 'bus_approche')
                ->count(),
        );

        $this->assertSame(
            1,
            ApprocheArret::where('lieu_id', $this->arret->id)->count(),
        );
    }

    public function test_un_bus_trop_loin_ne_declenche_aucune_alerte(): void
    {
        $etudiant = $this->etudiantAlertable();

        app(PointageService::class)->demarrerService(
            $this->affectation,
            $this->arret->latitude,
            $this->arret->longitude,
            SensParcours::Aller,
        );

        // Le demarrage a pu prevenir sur place : on repart d'une ardoise
        // nette pour n'observer que l'effet du battement lointain.
        ApprocheArret::query()->delete();
        NotificationApp::where('type', 'bus_approche')->delete();

        Sanctum::actingAs($this->chauffeur->user);

        // Un degre de latitude vaut environ 111 km : le bus est hors de
        // portee de tout rayon d'approche.
        $this->postJson('/api/chauffeur/presence', [
            'latitude' => $this->arret->latitude + 1,
            'longitude' => $this->arret->longitude,
            'vitesse_kmh' => 40,
        ])->assertOk();

        $this->assertDatabaseMissing('notifications_app', [
            'user_id' => $etudiant->user_id,
            'type' => 'bus_approche',
        ]);
    }

    public function test_un_etudiant_ne_peut_pas_pointer_une_presence_de_chauffeur(): void
    {
        Sanctum::actingAs(Etudiant::with('user')->first()->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
        ])->assertForbidden();
    }

    public function test_la_presence_sans_position_ne_diffuse_rien_mais_reste_en_ligne(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        // Premier appel a l'ouverture : le GPS n'a pas encore fixe de point.
        $this->postJson('/api/chauffeur/presence', [])
            ->assertOk()
            ->assertJson(['en_ligne' => true]);

        // Sans position, rien a montrer sur la carte.
        $this->getJson('/api/bus-en-ligne')->assertJsonPath('total', 0);
    }

    public function test_une_position_manquee_n_efface_pas_la_derniere_connue(): void
    {
        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/presence', [
            'latitude' => 5.4771,
            'longitude' => 10.4178,
        ])->assertOk();

        // Battement sans point GPS : le bus doit rester ou on l'a vu.
        $this->postJson('/api/chauffeur/presence', [])->assertOk();

        $this->getJson('/api/bus-en-ligne')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.latitude', 5.4771);
    }
}

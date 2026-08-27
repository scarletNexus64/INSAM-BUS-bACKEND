<?php

namespace Tests\Feature;

use App\Enums\SensParcours;
use App\Enums\StatutAbonnement;
use App\Models\Abonnement;
use App\Models\Affectation;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\Ligne;
use App\Models\Tarif;
use App\Models\Tournee;
use App\Services\BilletterieService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Billettique : le QR du pass etudiant, son scan par le chauffeur et
 * l'ecart de comptage qui en decoule (3.1 / 3.2).
 */
class BilletterieTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private Chauffeur $chauffeur;

    private Affectation $affectation;

    private $arret;

    private $terminus;

    protected function setUp(): void
    {
        parent::setUp();

        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $parcours = $ligne->parcoursAller();

        $this->arret = $parcours->lieuDepart();
        // La cloture d'un tour se pointe au terminus, pas au point de
        // ramassage : le controle de zone (3.4) porte sur lui.
        $this->terminus = $parcours->lieuTerminus();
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

    /** Etudiant muni d'un pass actif couvrant aujourd'hui. */
    private ?Abonnement $passCourant = null;

    private function etudiantAvecPass(int $trajets = 10): Etudiant
    {
        $etudiant = Etudiant::with('user')->first();

        $this->passCourant = Abonnement::create([
            'etudiant_id' => $etudiant->id,
            'tarif_id' => Tarif::where('code', 'pass_semaine')->first()->id,
            'date_debut' => today(),
            'date_fin' => today()->addDays(4),
            'montant_paye_fcfa' => 2000,
            'trajets_restants' => $trajets,
            'statut' => StatutAbonnement::Actif,
            'paye_le' => now(),
        ]);

        return $etudiant->refresh();
    }

    /** Ouvre un tour arrive au point de ramassage, pret a embarquer. */
    private function tourneeAuPoint(): Tournee
    {
        Sanctum::actingAs($this->chauffeur->user);

        $surPlace = ['latitude' => $this->arret->latitude, 'longitude' => $this->arret->longitude];

        $id = $this->postJson('/api/chauffeur/tournees/demarrer', [
            ...$surPlace,
            'sens' => SensParcours::Aller->value,
        ])->assertCreated()->json('tournee.id');

        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $surPlace)->assertOk();

        return Tournee::find($id);
    }

    public function test_le_pass_actif_donne_un_jeton_qr(): void
    {
        $etudiant = $this->etudiantAvecPass();
        Sanctum::actingAs($etudiant->user);

        $reponse = $this->getJson('/api/etudiant/pass/qr')->assertOk();

        $this->assertNotEmpty($reponse->json('jeton'));
        $this->assertSame(BilletterieService::VALIDITE_SECONDES, $reponse->json('validite_secondes'));
    }

    public function test_sans_pass_valide_aucun_jeton_n_est_delivre(): void
    {
        Sanctum::actingAs(Etudiant::with('user')->first()->user);

        $this->getJson('/api/etudiant/pass/qr')
            ->assertStatus(422)
            ->assertJsonPath('jeton', null);
    }

    public function test_le_scan_consomme_un_trajet_du_pass(): void
    {
        $etudiant = $this->etudiantAvecPass(10);
        $jeton = app(BilletterieService::class)->genererJeton($etudiant, $this->passCourant);
        $tournee = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", ['jeton' => $jeton])
            ->assertCreated()
            ->assertJsonPath('deja_valide', false)
            ->assertJsonPath('abonnement.trajets_restants', 9)
            ->assertJsonPath('comptage.embarquements_valides', 1);

        $this->assertDatabaseHas('trajets', [
            'etudiant_id' => $etudiant->id,
            'tournee_id' => $tournee->id,
            'mode_validation' => 'qr',
        ]);
    }

    public function test_un_second_scan_ne_debite_pas_deux_fois(): void
    {
        $etudiant = $this->etudiantAvecPass(10);
        $service = app(BilletterieService::class);
        $tournee = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => $service->genererJeton($etudiant, $this->passCourant),
        ])->assertCreated();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => $service->genererJeton($etudiant, $this->passCourant),
        ])
            ->assertOk()
            ->assertJsonPath('deja_valide', true)
            ->assertJsonPath('abonnement.trajets_restants', 9);

        $this->assertSame(1, $tournee->refresh()->embarquements_valides);
    }

    public function test_un_jeton_falsifie_est_refuse(): void
    {
        $this->etudiantAvecPass();
        $tournee = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => 'IB1.1.99999999.deadbeefdeadbeefdeadbeefdeadbeef',
        ])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'signature_invalide');
    }

    public function test_un_pass_epuise_refuse_l_embarquement(): void
    {
        $etudiant = $this->etudiantAvecPass(1);
        $service = app(BilletterieService::class);
        $tournee = $this->tourneeAuPoint();

        // Le dernier trajet passe et epuise le pass.
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => $service->genererJeton($etudiant, $this->passCourant),
        ])->assertCreated()->assertJsonPath('abonnement.trajets_restants', 0);

        // Le tour suivant ne lui ouvre plus aucun droit.
        Sanctum::actingAs($this->chauffeur->user);
        $surPlace = ['latitude' => $this->arret->latitude, 'longitude' => $this->arret->longitude];
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/effectif", $surPlace + ['effectif' => 1])->assertOk();
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/depart", $surPlace)->assertOk();
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/terminer", [
            'latitude' => $this->terminus->latitude,
            'longitude' => $this->terminus->longitude,
        ])->assertOk();

        $suivante = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$suivante->id}/scanner", [
            'jeton' => $service->genererJeton($etudiant, $this->passCourant),
        ])
            ->assertStatus(422)
            // Le QR designe ce pass precis : le refus nomme sa cause reelle
            // plutot que de pretendre que l'etudiant n'a aucun titre.
            ->assertJsonPath('raison', 'pass_epuise');
    }

    public function test_l_ecart_de_comptage_designe_les_passagers_sans_ticket(): void
    {
        $etudiant = $this->etudiantAvecPass();
        $service = app(BilletterieService::class);
        $tournee = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => $service->genererJeton($etudiant, $this->passCourant),
        ])->assertCreated();

        $surPlace = ['latitude' => $this->arret->latitude, 'longitude' => $this->arret->longitude];

        // Le chauffeur compte 4 personnes pour un seul ticket scanne.
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/effectif", $surPlace + ['effectif' => 4])->assertOk();

        $this->getJson("/api/chauffeur/tournees/{$tournee->id}/comptage")
            ->assertOk()
            ->assertJsonPath('comptage.embarquements_valides', 1)
            ->assertJsonPath('comptage.passagers_sans_ticket', 3)
            ->assertJsonPath('comptage.ecart_justifie', false);

        // Le depart reste bloque tant que l'ecart n'est pas motive.
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/depart", $surPlace)
            ->assertStatus(422)
            ->assertJsonPath('raison', 'ecart_non_justifie');

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/justifier-ecart", [
            'motif' => 'especes_bord',
        ])->assertOk()->assertJsonPath('comptage.ecart_justifie', true);

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/depart", $surPlace)->assertOk();
    }

    public function test_le_motif_autre_exige_un_commentaire(): void
    {
        $this->etudiantAvecPass();
        $tournee = $this->tourneeAuPoint();

        $surPlace = ['latitude' => $this->arret->latitude, 'longitude' => $this->arret->longitude];
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/effectif", $surPlace + ['effectif' => 3])->assertOk();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/justifier-ecart", ['motif' => 'autre'])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'commentaire_requis');

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/justifier-ecart", [
            'motif' => 'autre',
            'commentaire' => 'Groupe encadré par un enseignant.',
        ])->assertOk();
    }

    public function test_un_chauffeur_ne_scanne_pas_sur_le_tour_d_un_autre(): void
    {
        $etudiant = $this->etudiantAvecPass();
        $tournee = $this->tourneeAuPoint();

        $autre = Chauffeur::with('user')->where('id', '!=', $this->chauffeur->id)->first();

        if (! $autre) {
            $this->markTestSkipped('Un seul chauffeur en base.');
        }

        Sanctum::actingAs($autre->user);

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => app(BilletterieService::class)->genererJeton($etudiant, $this->passCourant),
        ])->assertForbidden();
    }
}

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
use App\Services\WalletService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Wallet du chauffeur : la recette des trajets scannes s'y accumule et il
 * la retire quand il veut.
 */
class WalletTest extends TestCase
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
        $this->arret = $ligne->parcoursAller()->lieuDepart();
        $this->chauffeur = Chauffeur::with('user')->first();

        $this->affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => $this->chauffeur->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 3,
            'statut' => 'planifiee',
        ]);
    }

    private function passActif(string $code, int $trajets, int $montant): Abonnement
    {
        return Abonnement::create([
            'etudiant_id' => Etudiant::first()->id,
            'tarif_id' => Tarif::where('code', $code)->first()->id,
            'date_debut' => today(),
            'date_fin' => today()->addDays(4),
            'montant_paye_fcfa' => $montant,
            'trajets_restants' => $trajets,
            'statut' => StatutAbonnement::Actif,
            'paye_le' => now(),
        ]);
    }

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

    public function test_la_valeur_d_un_trajet_est_le_prix_divise_par_les_trajets(): void
    {
        $wallets = app(WalletService::class);

        // Pass semaine : 2000 FCFA pour 10 trajets -> 200 FCFA la montee.
        $semaine = $this->passActif('pass_semaine', 10, 2000);
        $this->assertSame(200, $wallets->valeurTrajet($semaine));

        // Ticket unitaire : le prix entier revient au chauffeur.
        $unitaire = $this->passActif('ticket_unitaire', 1, 500);
        $this->assertSame(500, $wallets->valeurTrajet($unitaire));
    }

    public function test_un_scan_credite_le_wallet_du_chauffeur(): void
    {
        $pass = $this->passActif('pass_semaine', 10, 2000);
        $etudiant = Etudiant::with('user')->first();
        $billetterie = app(BilletterieService::class);
        $tournee = $this->tourneeAuPoint();

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", [
            'jeton' => $billetterie->genererJeton($etudiant, $pass),
        ])->assertCreated();

        $wallet = app(WalletService::class)->wallet($this->chauffeur);

        $this->assertSame(200, $wallet->solde_fcfa);
        $this->assertSame(200, $wallet->total_percu_fcfa);

        // Le mouvement explique la variation et fige le solde obtenu.
        $mouvement = $wallet->mouvements()->first();
        $this->assertSame('trajet', $mouvement->type);
        $this->assertSame(200, $mouvement->montant_fcfa);
        $this->assertSame(200, $mouvement->solde_apres_fcfa);
    }

    public function test_un_rescan_ne_credite_pas_deux_fois(): void
    {
        $pass = $this->passActif('pass_semaine', 10, 2000);
        $etudiant = Etudiant::with('user')->first();
        $billetterie = app(BilletterieService::class);
        $tournee = $this->tourneeAuPoint();

        $jeton = fn () => $billetterie->genererJeton($etudiant, $pass);

        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", ['jeton' => $jeton()])
            ->assertCreated();
        $this->postJson("/api/chauffeur/tournees/{$tournee->id}/scanner", ['jeton' => $jeton()])
            ->assertOk()
            ->assertJsonPath('deja_valide', true);

        $this->assertSame(200, app(WalletService::class)->wallet($this->chauffeur)->solde_fcfa);
    }

    public function test_le_chauffeur_consulte_son_wallet(): void
    {
        app(WalletService::class)->crediter($this->chauffeur, 600, 'Trajets du jour');

        Sanctum::actingAs($this->chauffeur->user);

        $this->getJson('/api/chauffeur/wallet')
            ->assertOk()
            ->assertJsonPath('solde_fcfa', 600)
            ->assertJsonPath('total_percu_fcfa', 600)
            ->assertJsonPath('retrait_minimum_fcfa', WalletService::RETRAIT_MINIMUM);
    }

    public function test_un_retrait_immobilise_la_somme_puis_la_solde(): void
    {
        $wallets = app(WalletService::class);
        $wallets->crediter($this->chauffeur, 1000, 'Trajets');

        $retrait = $wallets->demanderRetrait($this->chauffeur, 600, '237690000001');
        $wallet = $wallets->wallet($this->chauffeur)->refresh();

        // La somme a quitte le solde sans encore etre versee.
        $this->assertSame(400, $wallet->solde_fcfa);
        $this->assertSame(600, $wallet->solde_reserve_fcfa);

        $wallets->confirmerRetrait($retrait);
        $wallet->refresh();

        $this->assertSame(400, $wallet->solde_fcfa);
        $this->assertSame(0, $wallet->solde_reserve_fcfa);
        $this->assertSame(600, $wallet->total_retire_fcfa);
    }

    public function test_un_retrait_echoue_restitue_la_somme(): void
    {
        $wallets = app(WalletService::class);
        $wallets->crediter($this->chauffeur, 1000, 'Trajets');

        $retrait = $wallets->demanderRetrait($this->chauffeur, 600, '237690000001');
        $wallets->echouerRetrait($retrait, 'Numéro invalide');

        $wallet = $wallets->wallet($this->chauffeur)->refresh();

        // Rien ne doit rester bloque : le chauffeur retrouve son solde.
        $this->assertSame(1000, $wallet->solde_fcfa);
        $this->assertSame(0, $wallet->solde_reserve_fcfa);
        $this->assertSame(0, $wallet->total_retire_fcfa);
        $this->assertSame('echoue', $retrait->refresh()->statut);
    }

    public function test_un_retrait_superieur_au_solde_est_refuse(): void
    {
        $wallets = app(WalletService::class);
        $wallets->crediter($this->chauffeur, 300, 'Trajets');

        Sanctum::actingAs($this->chauffeur->user);

        $this->postJson('/api/chauffeur/wallet/retirer', [
            'montant' => 1000,
            'telephone' => '237690000001',
        ])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'solde_insuffisant');

        // Le solde reste intact apres un refus.
        $this->assertSame(300, $wallets->wallet($this->chauffeur)->refresh()->solde_fcfa);
    }

    public function test_deux_retraits_simultanes_ne_vident_pas_le_wallet_deux_fois(): void
    {
        $wallets = app(WalletService::class);
        $wallets->crediter($this->chauffeur, 1000, 'Trajets');

        $wallets->demanderRetrait($this->chauffeur, 600, '237690000001');

        // Un second retrait tant que le premier court serait une double sortie.
        $this->expectException(\App\Exceptions\WalletException::class);
        $wallets->demanderRetrait($this->chauffeur, 400, '237690000001');
    }

    public function test_la_somme_des_mouvements_egale_toujours_le_solde(): void
    {
        $wallets = app(WalletService::class);

        $wallets->crediter($this->chauffeur, 200, 'Trajet 1');
        $wallets->crediter($this->chauffeur, 200, 'Trajet 2');
        $wallets->crediter($this->chauffeur, 500, 'Trajet 3');
        $retrait = $wallets->demanderRetrait($this->chauffeur, 700, '237690000001');
        $wallets->echouerRetrait($retrait, 'Test');

        $wallet = $wallets->wallet($this->chauffeur)->refresh();

        $this->assertSame(
            $wallet->solde_fcfa,
            (int) $wallet->mouvements()->sum('montant_fcfa'),
        );
    }
}

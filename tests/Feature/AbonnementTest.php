<?php

namespace Tests\Feature;

use App\Enums\StatutAbonnement;
use App\Models\Abonnement;
use App\Models\Etudiant;
use App\Models\Tarif;
use App\Models\TransactionKpay;
use App\Services\AbonnementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Abonnements et tarification incitative (3.1). */
class AbonnementTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_la_grille_tarifaire_reprend_le_cahier_des_charges(): void
    {
        $reponse = $this->getJson('/api/tarifs')->assertOk();

        $ticket = collect($reponse->json('data'))->firstWhere('code', 'ticket_unitaire');
        $pass = collect($reponse->json('data'))->firstWhere('code', 'pass_semaine');

        // Ticket unitaire a 500 FCFA, pass semaine a 400 FCFA/jour sur 5 jours.
        $this->assertSame(500, $ticket['montant_fcfa']);
        $this->assertSame(400, $pass['montant_fcfa']);
        $this->assertSame(5, $pass['jours_couverts']);
        $this->assertSame(2000, $pass['montant_total_fcfa']);
    }

    public function test_le_pass_semaine_couvre_du_lundi_au_vendredi(): void
    {
        $abonnement = app(AbonnementService::class)->souscrire(
            Etudiant::first(),
            Tarif::where('code', 'pass_semaine')->first(),
            // Un mercredi : le pass doit demarrer au lundi de la meme semaine.
            CarbonImmutable::parse('2026-09-02'),
        );

        $this->assertSame('2026-08-31', $abonnement->date_debut->toDateString());
        $this->assertSame('2026-09-04', $abonnement->date_fin->toDateString());
        $this->assertSame(2000, $abonnement->montant_paye_fcfa);
        $this->assertSame(10, $abonnement->trajets_restants);
    }

    public function test_une_souscription_inachevee_est_remplacee_par_la_suivante(): void
    {
        $etudiant = Etudiant::first();
        $tarif = Tarif::where('code', 'pass_semaine')->first();
        $svc = app(AbonnementService::class);

        // Un achat interrompu ne doit pas bloquer l'etudiant a vie.
        $abandonne = $svc->souscrire($etudiant, $tarif, CarbonImmutable::parse('2026-09-02'));
        $repris = $svc->souscrire($etudiant, $tarif, CarbonImmutable::parse('2026-09-03'));

        $this->assertSame(StatutAbonnement::Annule, $abandonne->refresh()->statut);
        $this->assertSame(StatutAbonnement::EnAttente, $repris->statut);
    }

    public function test_deux_pass_de_meme_nature_se_rechargent(): void
    {
        $etudiant = Etudiant::first();
        $tarif = Tarif::where('code', 'ticket_unitaire')->first();
        $svc = app(AbonnementService::class);

        // Un etudiant qui fait plus d'allers-retours que prevu rachete le
        // meme ticket : les trajets s'ajoutent au titre existant.
        $pass = $svc->confirmerPaiement($svc->souscrire($etudiant, $tarif));
        $recharge = $svc->souscrire($etudiant, $tarif);

        // Un seul pass, recharge, plutot qu'un doublon a choisir a la montee.
        $this->assertSame($pass->id, $recharge->id);
        $this->assertSame(1, $etudiant->abonnements()->count());

        // Le pass reste utilisable pour ce qui est deja paye.
        $this->assertSame(StatutAbonnement::Actif, $recharge->statut);
        $this->assertTrue($recharge->estUtilisable());

        // Les trajets neufs attendent leur reglement.
        $this->assertSame(1, $recharge->trajets_restants);
        $this->assertSame(1, $recharge->trajets_en_attente);
        $this->assertSame(500, $recharge->montantARegler());

        // Une fois regles, ils rejoignent le compteur utilisable.
        $paye = $svc->confirmerPaiement($recharge);

        $this->assertSame(2, $paye->trajets_restants);
        $this->assertSame(0, $paye->trajets_en_attente);
        $this->assertSame(0, $paye->montantARegler());
    }

    public function test_deux_natures_differentes_coexistent_sans_se_cumuler(): void
    {
        $etudiant = Etudiant::first();
        $svc = app(AbonnementService::class);

        // Un forfait semaine et un ticket d'appoint ne se confondent pas :
        // chacun garde sa duree et son compteur.
        $semaine = $svc->confirmerPaiement($svc->souscrire(
            $etudiant,
            Tarif::where('code', 'pass_semaine')->first(),
        ));
        $unitaire = $svc->souscrire($etudiant, Tarif::where('code', 'ticket_unitaire')->first());

        $this->assertNotSame($semaine->id, $unitaire->id);
        $this->assertSame(2, $etudiant->abonnements()->count());
        $this->assertSame(0, $semaine->refresh()->trajets_en_attente);
    }

    public function test_une_souscription_impayee_d_une_autre_nature_survit(): void
    {
        $etudiant = Etudiant::first();
        $svc = app(AbonnementService::class);

        // L'abandon d'un achat interrompu ne vaut que pour la meme nature.
        $semaine = $svc->souscrire($etudiant, Tarif::where('code', 'pass_semaine')->first());
        $svc->souscrire($etudiant, Tarif::where('code', 'ticket_unitaire')->first());

        $this->assertSame(StatutAbonnement::EnAttente, $semaine->refresh()->statut);
    }

    public function test_un_paiement_en_cours_n_est_pas_abandonne(): void
    {
        $etudiant = Etudiant::first();
        $tarif = Tarif::where('code', 'ticket_unitaire')->first();
        $svc = app(AbonnementService::class);

        $enCours = $svc->souscrire($etudiant, $tarif);

        // KPay tient le paiement : l'annuler couperait un encaissement que
        // l'operateur s'apprete a confirmer.
        TransactionKpay::create([
            'type' => 'deposit',
            'external_id' => 'IB-SUB-TESTCUMUL1',
            'statut' => 'PENDING',
            'montant' => $enCours->montant_paye_fcfa,
            'devise' => 'XAF',
            'payable_type' => Abonnement::class,
            'payable_id' => $enCours->id,
        ]);

        $svc->souscrire($etudiant, $tarif);

        $this->assertSame(StatutAbonnement::EnAttente, $enCours->refresh()->statut);
    }

    public function test_l_abonnement_devient_utilisable_une_fois_paye(): void
    {
        $svc = app(AbonnementService::class);
        $abonnement = $svc->souscrire(Etudiant::first(), Tarif::where('code', 'ticket_unitaire')->first());

        $this->assertSame(StatutAbonnement::EnAttente, $abonnement->statut);
        $this->assertFalse($abonnement->estUtilisable());

        $abonnement = $svc->confirmerPaiement($abonnement, 'RECU-001');

        $this->assertSame(StatutAbonnement::Actif, $abonnement->statut);
        $this->assertTrue($abonnement->estUtilisable());
    }

    public function test_un_etudiant_souscrit_depuis_l_api(): void
    {
        $etudiant = Etudiant::with('user')->first();
        Sanctum::actingAs($etudiant->user);

        $this->postJson('/api/etudiant/abonnements', [
            'tarif_id' => Tarif::where('code', 'pass_semaine')->first()->id,
            'moyen_paiement' => 'mobile_money',
        ])
            ->assertCreated()
            ->assertJsonPath('abonnement.statut', 'en_attente');
    }

    public function test_les_abonnements_echus_passent_en_expire(): void
    {
        $svc = app(AbonnementService::class);
        $abonnement = $svc->souscrire(Etudiant::first(), Tarif::where('code', 'ticket_unitaire')->first());
        $svc->confirmerPaiement($abonnement);

        $abonnement->update(['date_fin' => today()->subDay()]);
        $svc->expirerAbonnementsEchus();

        $this->assertSame(StatutAbonnement::Expire, $abonnement->refresh()->statut);
    }
}

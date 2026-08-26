<?php

namespace Tests\Feature;

use App\Enums\StatutAbonnement;
use App\Models\Etudiant;
use App\Models\Tarif;
use App\Services\AbonnementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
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

    public function test_deux_abonnements_ne_peuvent_se_chevaucher(): void
    {
        $etudiant = Etudiant::first();
        $tarif = Tarif::where('code', 'pass_semaine')->first();
        $svc = app(AbonnementService::class);

        $svc->souscrire($etudiant, $tarif, CarbonImmutable::parse('2026-09-02'));

        $this->expectException(RuntimeException::class);
        $svc->souscrire($etudiant, $tarif, CarbonImmutable::parse('2026-09-03'));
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

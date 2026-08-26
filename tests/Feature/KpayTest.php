<?php

namespace Tests\Feature;

use App\Enums\StatutAbonnement;
use App\Exceptions\KpayException;
use App\Models\Abonnement;
use App\Models\Chauffeur;
use App\Models\CloturePaie;
use App\Models\Etudiant;
use App\Models\Parametre;
use App\Models\Tarif;
use App\Models\TransactionKpay;
use App\Models\WebhookKpay;
use App\Services\AbonnementService;
use App\Services\Kpay\KpayConfig;
use App\Services\Kpay\KpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Integration KPay : configuration en base, encaissements et versements. */
class KpayTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Parametre::ecrire(KpayConfig::CLE_API, 'kpay_test_CLE', KpayConfig::GROUPE, chiffre: true);
        Parametre::ecrire(KpayConfig::CLE_SECRETE, 'a1b2c3d4e5f60718293a4b5c6d7e8f901a2b3c4d5e6f70819a2b3c4d5e6f7081', KpayConfig::GROUPE, chiffre: true);
        Parametre::ecrire(KpayConfig::SECRET_WEBHOOK, 'whsec_TEST', KpayConfig::GROUPE, chiffre: true);
        Parametre::ecrire(KpayConfig::ACTIF, '1', KpayConfig::GROUPE);
    }

    public function test_les_cles_sont_chiffrees_en_base_et_relues_en_clair(): void
    {
        $brut = Parametre::where('cle', KpayConfig::CLE_API)->first()->valeur;

        $this->assertNotSame('kpay_test_CLE', $brut);
        $this->assertSame('kpay_test_CLE', app(KpayConfig::class)->cleApi());
    }

    public function test_l_environnement_decoule_du_prefixe_de_la_cle(): void
    {
        $config = app(KpayConfig::class);
        $this->assertTrue($config->estModeTest());

        Parametre::ecrire(KpayConfig::CLE_API, 'kpay_live_CLE', KpayConfig::GROUPE, chiffre: true);
        $this->assertFalse(app(KpayConfig::class)->estModeTest());
    }

    public function test_aucun_appel_n_est_emis_si_l_integration_est_desactivee(): void
    {
        Http::fake();
        Parametre::ecrire(KpayConfig::ACTIF, '0', KpayConfig::GROUPE);

        $this->expectException(KpayException::class);

        app(KpayService::class)->encaisserAbonnement($this->abonnement());

        Http::assertNothingSent();
    }

    private function abonnement(): Abonnement
    {
        return app(AbonnementService::class)
            ->souscrire(Etudiant::with('user')->first(), Tarif::where('code', 'pass_semaine')->first())
            ->load('tarif');
    }

    public function test_l_encaissement_cree_une_transaction_et_appelle_kpay(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_1', 'reference' => 'KPAY-DEP-1', 'status' => 'PENDING',
            'amount' => 2000, 'currency' => 'XAF', 'provider' => 'MTN_MOMO_CMR',
            'country' => 'CMR', 'isTest' => true,
        ], 201)]);

        $transaction = app(KpayService::class)->encaisserAbonnement($this->abonnement());

        $this->assertSame('deposit', $transaction->type);
        $this->assertSame('pay_1', $transaction->kpay_id);
        $this->assertSame('PENDING', $transaction->statut);

        // Les cles sont bien transmises en en-tetes, et le numero normalise (sans + ni 0).
        Http::assertSent(function ($request) {
            return $request->hasHeader('X-API-Key', 'kpay_test_CLE')
                && $request->hasHeader('X-Secret-Key', 'a1b2c3d4e5f60718293a4b5c6d7e8f901a2b3c4d5e6f70819a2b3c4d5e6f7081')
                && ! str_starts_with($request['phoneNumber'], '+');
        });
    }

    public function test_le_webhook_signe_active_l_abonnement(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_2', 'reference' => 'KPAY-DEP-2', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        $charge = [
            'event' => 'payment.completed',
            'paymentId' => 'pay_2',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
            'completedAt' => now()->toIso8601String(),
        ];

        $this->postJson('/api/webhooks/kpay', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'payment.completed',
        ])->assertOk();

        $this->assertSame('COMPLETED', $transaction->refresh()->statut);
        $this->assertSame(StatutAbonnement::Actif, $abonnement->refresh()->statut);
    }

    public function test_l_url_dediee_aux_depots_active_l_abonnement(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_dep', 'reference' => 'KPAY-DEP-9', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        $charge = [
            'event' => 'payment.completed',
            'paymentId' => 'pay_dep',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
        ];

        $this->postJson('/api/webhook/deposit', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'payment.completed',
        ])->assertOk();

        $this->assertSame(StatutAbonnement::Actif, $abonnement->refresh()->statut);
    }

    public function test_un_evenement_adresse_a_la_mauvaise_url_n_est_pas_applique(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_mal', 'reference' => 'KPAY-DEP-10', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        // Un encaissement presente sur l'URL des retraits : rien ne doit bouger.
        $charge = [
            'event' => 'payment.completed',
            'paymentId' => 'pay_mal',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
        ];

        $this->postJson('/api/webhook/payout', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'payment.completed',
        ])->assertStatus(202);

        $this->assertSame('PENDING', $transaction->refresh()->statut);
        $this->assertSame(StatutAbonnement::EnAttente, $abonnement->refresh()->statut);
    }

    public function test_un_remboursement_abouti_annule_le_pass(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_remb', 'reference' => 'KPAY-DEP-11', 'status' => 'COMPLETED', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        // L'encaissement a bien active le pass avant le remboursement.
        $this->assertSame(StatutAbonnement::Actif, $abonnement->refresh()->statut);

        $charge = [
            'event' => 'refund.completed',
            'refundId' => 'ref_1',
            'originalPaymentId' => 'pay_remb',
            'status' => 'COMPLETED',
            'reason' => 'Trajet annulé',
        ];

        $this->postJson('/api/webhook/refunds', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'refund.completed',
        ])->assertOk();

        $this->assertSame('REFUNDED', $transaction->refresh()->statut);

        $abonnement->refresh();
        $this->assertSame(StatutAbonnement::Annule, $abonnement->statut);
        $this->assertSame(0, $abonnement->trajets_restants);
        $this->assertFalse($abonnement->estUtilisable());
    }

    public function test_un_remboursement_echoue_laisse_le_pass_intact(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_rk', 'reference' => 'KPAY-DEP-12', 'status' => 'COMPLETED', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        app(KpayService::class)->encaisserAbonnement($abonnement);

        $charge = [
            'event' => 'refund.failed',
            'refundId' => 'ref_2',
            'originalPaymentId' => 'pay_rk',
            'status' => 'FAILED',
        ];

        $this->postJson('/api/webhook/refunds', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'refund.failed',
        ])->assertOk();

        $this->assertSame(StatutAbonnement::Actif, $abonnement->refresh()->statut);
    }

    public function test_les_urls_de_callback_suivent_l_adresse_publique(): void
    {
        Parametre::ecrire(KpayConfig::URL_PUBLIQUE, 'https://tunnel.example.dev/', KpayConfig::GROUPE);

        $urls = app(KpayConfig::class)->urlsWebhook();

        $this->assertSame('https://tunnel.example.dev/api/webhook/kpay', $urls['generique']);
        $this->assertSame('https://tunnel.example.dev/api/webhook/deposit', $urls['depots']);
        $this->assertSame('https://tunnel.example.dev/api/webhook/payout', $urls['retraits']);
        $this->assertSame('https://tunnel.example.dev/api/webhook/refunds', $urls['remboursements']);
    }

    public function test_un_webhook_mal_signe_est_rejete_et_ne_change_rien(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_3', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        $charge = [
            'paymentId' => 'pay_3',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
        ];

        $this->postJson('/api/webhooks/kpay', $charge, [
            'X-KPAY-Signature' => 'signature_invalide',
            'X-KPAY-Event' => 'payment.completed',
        ])->assertStatus(401);

        $this->assertSame('PENDING', $transaction->refresh()->statut);
        $this->assertSame(StatutAbonnement::EnAttente, $abonnement->refresh()->statut);

        // La tentative reste tracee pour l'audit.
        $this->assertSame(1, WebhookKpay::where('signature_valide', false)->count());
    }

    public function test_le_rejeu_d_un_webhook_est_sans_effet(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'id' => 'pay_4', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $abonnement = $this->abonnement();
        $transaction = app(KpayService::class)->encaisserAbonnement($abonnement);

        $charge = [
            'paymentId' => 'pay_4',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
            'completedAt' => now()->toIso8601String(),
        ];
        $entetes = [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'payment.completed',
        ];

        $this->postJson('/api/webhooks/kpay', $charge, $entetes)->assertOk();
        $paiement = $abonnement->refresh()->paye_le;

        $this->postJson('/api/webhooks/kpay', $charge, $entetes)->assertOk();

        $this->assertTrue($abonnement->refresh()->paye_le->eq($paiement));
    }

    private function cloture(int $net = 2500): CloturePaie
    {
        return CloturePaie::create([
            'periode' => now()->format('Y-m'),
            'chauffeur_id' => Chauffeur::first()->id,
            'net_a_payer_fcfa' => $net,
            'statut' => 'cloturee',
        ]);
    }

    public function test_le_versement_des_primes_appelle_le_retrait_kpay(): void
    {
        Http::fake(['*/api/v1/payments/withdraw' => Http::response([
            'id' => 'wdr_1', 'reference' => 'KPAY-WD-1', 'status' => 'PENDING',
            'amount' => 2500, 'netAmount' => 2375, 'feeAmount' => 125, 'isTest' => true,
        ], 201)]);

        $transaction = app(KpayService::class)->verserPrimes($this->cloture());

        $this->assertSame('payout', $transaction->type);
        $this->assertSame(2375, $transaction->montant_net);
        $this->assertSame(125, $transaction->frais);
    }

    public function test_un_versement_sous_le_minimum_est_refuse(): void
    {
        Http::fake();

        $this->expectException(KpayException::class);

        app(KpayService::class)->verserPrimes($this->cloture(50));
    }

    public function test_le_double_versement_est_refuse(): void
    {
        Http::fake(['*/api/v1/payments/withdraw' => Http::response([
            'id' => 'wdr_2', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $cloture = $this->cloture();
        app(KpayService::class)->verserPrimes($cloture);

        $this->expectException(KpayException::class);
        app(KpayService::class)->verserPrimes($cloture->refresh());
    }

    public function test_le_webhook_payout_marque_la_cloture_payee(): void
    {
        Http::fake(['*/api/v1/payments/withdraw' => Http::response([
            'id' => 'wdr_3', 'status' => 'PENDING', 'isTest' => true,
        ], 201)]);

        $cloture = $this->cloture();
        $transaction = app(KpayService::class)->verserPrimes($cloture);

        $charge = [
            'paymentId' => 'wdr_3',
            'externalId' => $transaction->external_id,
            'status' => 'COMPLETED',
        ];

        $this->postJson('/api/webhooks/kpay', $charge, [
            'X-KPAY-Signature' => hash_hmac('sha256', json_encode($charge), 'whsec_TEST'),
            'X-KPAY-Event' => 'payout.completed',
        ])->assertOk();

        $this->assertSame('payee', $cloture->refresh()->statut);
    }

    public function test_un_echec_kpay_marque_la_transaction_en_erreur(): void
    {
        Http::fake(['*/api/v1/payments/init' => Http::response([
            'statusCode' => 400, 'message' => 'Montant hors limites', 'error' => 'Bad Request',
        ], 400)]);

        try {
            app(KpayService::class)->encaisserAbonnement($this->abonnement());
            $this->fail('Une KpayException était attendue.');
        } catch (KpayException $e) {
            $this->assertSame('Montant hors limites', $e->getMessage());
        }

        $transaction = TransactionKpay::latest('id')->first();
        $this->assertSame('FAILED', $transaction->statut);
        $this->assertSame('Montant hors limites', $transaction->motif_echec);
    }
}

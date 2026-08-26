<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Enums\MotifEcartEffectif;
use App\Enums\SensParcours;
use App\Enums\StatutTournee;
use App\Models\Affectation;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\CloturePaie;
use App\Models\Ligne;
use App\Models\Prime;
use App\Models\User;
use App\Services\PointageService;
use App\Services\PrimeService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Systeme de primes chauffeurs (3.3) et arbitrage des anomalies (3.4). */
class PrimeTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private function contexte(): array
    {
        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $chauffeur = Chauffeur::first();

        $affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => $chauffeur->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 2,
            'statut' => 'planifiee',
        ]);

        return [
            $chauffeur,
            $affectation,
            $ligne->parcoursAller()->lieuDepart(),
            $ligne->parcoursAller()->lieuTerminus(),
        ];
    }

    /** Deroule un tour complet, en simulant une duree de trajet realiste. */
    private function tourComplet(Affectation $affectation, $arret, $campus, int $effectif = 20): void
    {
        $svc = app(PointageService::class);

        $tournee = $svc->demarrerService(
            $affectation->refresh(),
            $arret->latitude,
            $arret->longitude,
            SensParcours::Aller,
        );
        $svc->arriverAuPoint($tournee, $arret->latitude, $arret->longitude);
        $svc->saisirEffectif($tournee->refresh(), $effectif, $arret->latitude, $arret->longitude);
        // Aucun QR n'est scanne dans ce scenario centre sur les primes :
        // l'ecart de comptage est motive pour laisser partir le bus.
        $svc->justifierEcart($tournee->refresh(), MotifEcartEffectif::EspecesBord);
        $svc->partirVersCampus($tournee->refresh(), $arret->latitude, $arret->longitude);

        // Sans ce recul, la cloture instantanee serait vue comme une anomalie de duree.
        $tournee->refresh()->update(['depart_le' => now()->subMinutes(28)]);

        $svc->terminerTour($tournee->refresh(), $campus->latitude, $campus->longitude);
    }

    public function test_un_tour_valide_credite_la_prime_de_tour(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();

        $this->tourComplet($affectation, $arret, $campus);

        $prime = Prime::where('chauffeur_id', $chauffeur->id)
            ->where('type', PrimeService::PRIME_TOUR)
            ->first();

        $this->assertNotNull($prime);
        $this->assertSame(500, $prime->montant_fcfa);
    }

    public function test_un_tour_trop_rapide_est_marque_en_anomalie_et_ne_paie_pas(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PointageService::class);

        $tournee = $svc->demarrerService(
            $affectation,
            $arret->latitude,
            $arret->longitude,
            SensParcours::Aller,
        );
        $svc->arriverAuPoint($tournee, $arret->latitude, $arret->longitude);
        $svc->saisirEffectif($tournee->refresh(), 15, $arret->latitude, $arret->longitude);
        $svc->justifierEcart($tournee->refresh(), MotifEcartEffectif::EspecesBord);
        $svc->partirVersCampus($tournee->refresh(), $arret->latitude, $arret->longitude);
        // Cloture immediate : duree bien inferieure a la reference de la ligne.
        $tournee = $svc->terminerTour($tournee->refresh(), $campus->latitude, $campus->longitude);

        $this->assertTrue($tournee->anomalie_duree);
        $this->assertSame(0, Prime::where('tournee_id', $tournee->id)->count());
    }

    public function test_la_regularisation_debloque_la_prime(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PointageService::class);

        $tournee = $svc->demarrerService(
            $affectation,
            $arret->latitude,
            $arret->longitude,
            SensParcours::Aller,
        );
        $svc->arriverAuPoint($tournee, $arret->latitude, $arret->longitude);
        $svc->saisirEffectif($tournee->refresh(), 15, $arret->latitude, $arret->longitude);
        $svc->justifierEcart($tournee->refresh(), MotifEcartEffectif::EspecesBord);
        $svc->partirVersCampus($tournee->refresh(), $arret->latitude, $arret->longitude);
        $tournee = $svc->terminerTour($tournee->refresh(), $campus->latitude, $campus->longitude);

        $admin = User::where('role', RoleUtilisateur::Admin)->first();
        $prime = app(PrimeService::class)->regulariserTour($tournee, $admin, 'Trajet vérifié');

        $this->assertNotNull($prime);
        $this->assertFalse($tournee->refresh()->anomalie_duree);
        $this->assertStringContainsString('Régularisé', $tournee->note_anomalie);
    }

    public function test_la_prime_d_assiduite_exige_100_pourcent_des_tours(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PrimeService::class);
        $jour = CarbonImmutable::today();

        // Un seul tour sur les deux prevus : pas d'assiduite.
        $this->tourComplet($affectation, $arret, $campus);
        $this->assertNull($svc->evaluerAssiduiteJournaliere($chauffeur, $jour));

        // Le second tour complete la journee.
        $this->tourComplet($affectation, $arret, $campus);
        $prime = $svc->evaluerAssiduiteJournaliere($chauffeur, $jour);

        $this->assertNotNull($prime);
        $this->assertSame(500, $prime->montant_fcfa);
    }

    public function test_le_credit_des_primes_est_idempotent(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PrimeService::class);

        $this->tourComplet($affectation, $arret, $campus);
        $tournee = $affectation->tournees()->where('statut', StatutTournee::Termine)->first();

        // Un rejeu de l'evenement ne doit pas dupliquer la prime.
        $svc->crediterPrimeTour($tournee);
        $svc->crediterPrimeTour($tournee);

        $this->assertSame(1, Prime::where('tournee_id', $tournee->id)->count());
    }

    public function test_le_recapitulatif_applique_la_formule_du_cahier_des_charges(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PrimeService::class);

        $this->tourComplet($affectation, $arret, $campus);
        $this->tourComplet($affectation, $arret, $campus);
        $svc->evaluerAssiduiteJournaliere($chauffeur, CarbonImmutable::today());
        $svc->appliquerPenalite($chauffeur, 'Retard au dépôt', 300);

        $recap = $svc->recapitulatif($chauffeur, now()->format('Y-m'));

        // 2 tours x 500 + 500 d'assiduite = 1500 de primes ; net = 1500 - 300.
        $this->assertSame(2, $recap['tours_valides']);
        $this->assertSame(1, $recap['jours_assiduite']);
        $this->assertSame(1500, $recap['total_primes_fcfa']);
        $this->assertSame(300, $recap['total_penalites_fcfa']);
        $this->assertSame(1200, $recap['net_a_payer_fcfa']);
    }

    public function test_la_cloture_fige_le_recapitulatif_et_marque_les_primes_payees(): void
    {
        [$chauffeur, $affectation, $arret, $campus] = $this->contexte();
        $svc = app(PrimeService::class);
        $periode = now()->format('Y-m');

        $this->tourComplet($affectation, $arret, $campus);
        $svc->cloturerPeriode($periode, User::where('role', RoleUtilisateur::Admin)->first());

        $cloture = CloturePaie::where('chauffeur_id', $chauffeur->id)
            ->where('periode', $periode)
            ->first();

        $this->assertNotNull($cloture);
        $this->assertSame(1, $cloture->tours_valides);
        $this->assertSame(500, $cloture->net_a_payer_fcfa);
        $this->assertSame('cloturee', $cloture->statut);
        $this->assertSame(20, $cloture->effectif_transporte);

        $this->assertSame(
            0,
            Prime::where('chauffeur_id', $chauffeur->id)->where('statut', 'en_attente')->count(),
        );
    }
}

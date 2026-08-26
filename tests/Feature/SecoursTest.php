<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Enums\StatutBus;
use App\Enums\StatutPanne;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\NotificationApp;
use App\Models\Prime;
use App\Models\User;
use App\Services\PrimeService;
use App\Services\SecoursService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Module pannes, missions de secours et controle croise de la prime (3.3 / 3.4). */
class SecoursTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    private function declarer(): \App\Models\Panne
    {
        return app(SecoursService::class)->declarerPanne(
            Chauffeur::first(),
            Bus::first(),
            null,
            [
                'type_panne' => 'mecanique',
                'description' => 'Surchauffe moteur',
                'latitude' => 12.38,
                'longitude' => -1.54,
                'passagers_immobilises' => 20,
            ],
        );
    }

    public function test_la_declaration_met_le_bus_en_panne_et_alerte_les_gestionnaires(): void
    {
        $panne = $this->declarer();

        $this->assertSame(StatutPanne::Declaree, $panne->statut);
        $this->assertSame(StatutBus::EnPanne, $panne->bus->refresh()->statut);

        // Administrateur et gestionnaire de flotte sont prevenus.
        $destinataires = NotificationApp::where('type', 'panne')->pluck('user_id');
        $roles = User::whereIn('id', $destinataires)->pluck('role');

        $this->assertTrue($roles->contains(RoleUtilisateur::Gestionnaire));
        $this->assertTrue($roles->contains(RoleUtilisateur::Admin));
    }

    public function test_l_affectation_semi_automatique_choisit_un_autre_chauffeur(): void
    {
        $panne = $this->declarer();

        $mission = app(SecoursService::class)->affecterSecours($panne, null, User::first());

        $this->assertSame('semi_automatique', $mission->mode_affectation);
        $this->assertNotSame($panne->chauffeur_id, $mission->chauffeur_id);
        $this->assertSame(StatutPanne::PriseEnCharge, $panne->refresh()->statut);

        // Le chauffeur de secours est notifie de sa mission.
        $this->assertSame(
            1,
            NotificationApp::where('type', 'mission_secours')
                ->where('user_id', $mission->chauffeur->user_id)
                ->count(),
        );
    }

    public function test_le_controle_croise_bloque_la_prime_sans_passager_recupere(): void
    {
        $svc = app(SecoursService::class);
        $mission = $svc->affecterSecours($this->declarer(), null, User::first());

        $svc->accepterMission($mission);
        $svc->demarrerMission($mission->refresh());

        // Panne confirmee mais aucun passager pris en charge : la prime n'est pas due.
        $mission = $svc->terminerMission($mission->refresh(), 0, true);

        $this->assertFalse($mission->prise_en_charge_confirmee);
        $this->assertFalse($mission->ouvreDroitAPrime());
        $this->assertSame(0, Prime::where('mission_secours_id', $mission->id)->count());
    }

    public function test_une_mission_aboutie_credite_la_prime_de_secours(): void
    {
        $svc = app(SecoursService::class);
        $panne = $this->declarer();
        $mission = $svc->affecterSecours($panne, null, User::first());

        $svc->accepterMission($mission);
        $svc->demarrerMission($mission->refresh());
        $mission = $svc->terminerMission($mission->refresh(), 20, true);

        $this->assertTrue($mission->ouvreDroitAPrime());

        $prime = Prime::where('mission_secours_id', $mission->id)
            ->where('type', PrimeService::PRIME_SECOURS)
            ->first();

        $this->assertNotNull($prime);
        $this->assertSame(2000, $prime->montant_fcfa);

        // La panne est soldee et le bus de secours redevient disponible.
        $this->assertSame(StatutPanne::Resolue, $panne->refresh()->statut);
        $this->assertSame(StatutBus::Disponible, $mission->bus->refresh()->statut);
    }

    public function test_une_seule_mission_par_panne(): void
    {
        $svc = app(SecoursService::class);
        $panne = $this->declarer();

        $premiere = $svc->affecterSecours($panne, null, User::first());
        $seconde = $svc->affecterSecours($panne->refresh(), null, User::first());

        $this->assertSame($premiere->id, $seconde->id);
    }
}

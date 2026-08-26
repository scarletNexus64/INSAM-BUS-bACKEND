<?php

namespace Tests\Feature;

use App\Enums\SensParcours;
use App\Models\Affectation;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\Ligne;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Cycle de pointage cote chauffeur (3.2) et regles anti-fraude (3.4). */
class PointageApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private Chauffeur $chauffeur;

    private Affectation $affectation;

    private $arret;

    private $campus;

    protected function setUp(): void
    {
        parent::setUp();

        // Le tour du matin part du premier lieu du parcours aller et
        // s'acheve a son terminus, le campus.
        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $parcours = $ligne->parcoursAller();

        $this->arret = $parcours->lieuDepart();
        $this->campus = $parcours->lieuTerminus();
        $this->chauffeur = Chauffeur::with('user')->first();

        $this->affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => $this->chauffeur->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 2,
            'statut' => 'planifiee',
        ]);

        Sanctum::actingAs($this->chauffeur->user);
    }

    private function surPlace(): array
    {
        return ['latitude' => $this->arret->latitude, 'longitude' => $this->arret->longitude];
    }

    /** Demarrage du tour du matin, sens impose pour ne pas dependre de l'heure. */
    private function demarrage(): array
    {
        return [...$this->surPlace(), 'sens' => SensParcours::Aller->value];
    }

    public function test_le_cycle_complet_de_pointage_aboutit(): void
    {
        $demarrage = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage());
        $demarrage->assertCreated();
        $id = $demarrage->json('tournee.id');

        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace())
            ->assertOk()
            ->assertJsonPath('tournee.statut', 'embarquement');

        $this->postJson("/api/chauffeur/tournees/{$id}/effectif", $this->surPlace() + ['effectif' => 22])
            ->assertOk()
            ->assertJsonPath('tournee.effectif_embarque', 22);

        // Aucun QR n'a ete scanne : les 22 passagers comptes sont sans ticket,
        // et le depart reste bloque tant que l'ecart n'est pas justifie.
        $this->postJson("/api/chauffeur/tournees/{$id}/depart", $this->surPlace())
            ->assertStatus(422)
            ->assertJsonPath('raison', 'ecart_non_justifie');

        $this->postJson("/api/chauffeur/tournees/{$id}/justifier-ecart", [
            'motif' => 'especes_bord',
        ])->assertOk()->assertJsonPath('comptage.passagers_sans_ticket', 22);

        $this->postJson("/api/chauffeur/tournees/{$id}/depart", $this->surPlace())
            ->assertOk()
            ->assertJsonPath('tournee.statut', 'en_transit');

        $this->postJson("/api/chauffeur/tournees/{$id}/terminer", [
            'latitude' => $this->campus->latitude,
            'longitude' => $this->campus->longitude,
        ])
            ->assertOk()
            ->assertJsonPath('tournee.statut', 'termine');
    }

    public function test_le_pointage_hors_zone_est_refuse(): void
    {
        $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');

        // Un demi-degre de latitude place le chauffeur a des dizaines de kilometres.
        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", [
            'latitude' => $this->arret->latitude + 0.5,
            'longitude' => $this->arret->longitude,
        ])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'hors_zone');
    }

    public function test_la_sequence_des_etapes_est_imposee(): void
    {
        $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');

        // L'effectif ne peut pas etre saisi avant l'arrivee au point.
        $this->postJson("/api/chauffeur/tournees/{$id}/effectif", $this->surPlace() + ['effectif' => 10])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'sequence_rompue');
    }

    public function test_l_effectif_ne_peut_depasser_la_capacite(): void
    {
        $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');
        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace());

        // 999 depasse la borne du FormRequest : on teste ici la regle metier,
        // avec une valeur valide au format mais superieure a la capacite du bus.
        $capacite = $this->affectation->bus->capacite;

        $this->postJson("/api/chauffeur/tournees/{$id}/effectif", $this->surPlace() + ['effectif' => $capacite + 1])
            ->assertStatus(422)
            ->assertJsonPath('raison', 'effectif_hors_capacite');

        // La borne de format reste appliquee en amont par la validation.
        $this->postJson("/api/chauffeur/tournees/{$id}/effectif", $this->surPlace() + ['effectif' => 999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('effectif');
    }

    public function test_une_etape_ne_peut_etre_pointee_deux_fois(): void
    {
        $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');
        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace())->assertOk();

        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace())
            ->assertStatus(422)
            ->assertJsonPath('raison', 'etape_deja_pointee');
    }

    public function test_un_chauffeur_ne_pointe_pas_le_tour_d_un_autre(): void
    {
        $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');

        $autre = Chauffeur::with('user')->where('id', '!=', $this->chauffeur->id)->first();
        Sanctum::actingAs($autre->user);

        $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace())
            ->assertForbidden();
    }

    public function test_un_etudiant_n_accede_pas_aux_routes_chauffeur(): void
    {
        Sanctum::actingAs(Etudiant::with('user')->first()->user);

        $this->getJson('/api/chauffeur/service-du-jour')->assertForbidden();
    }

    public function test_les_tours_sont_limites_au_nombre_prevu(): void
    {
        for ($i = 0; $i < $this->affectation->tours_prevus; $i++) {
            $id = $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())->json('tournee.id');
            $this->postJson("/api/chauffeur/tournees/{$id}/arrivee-point", $this->surPlace());
            $this->postJson("/api/chauffeur/tournees/{$id}/effectif", $this->surPlace() + ['effectif' => 10]);
            $this->postJson("/api/chauffeur/tournees/{$id}/justifier-ecart", ['motif' => 'especes_bord']);
            $this->postJson("/api/chauffeur/tournees/{$id}/depart", $this->surPlace());
            $this->postJson("/api/chauffeur/tournees/{$id}/terminer", [
                'latitude' => $this->campus->latitude,
                'longitude' => $this->campus->longitude,
            ])->assertOk();
        }

        $this->postJson('/api/chauffeur/tournees/demarrer', $this->demarrage())
            ->assertStatus(422)
            ->assertJsonPath('raison', 'tours_epuises');
    }
}

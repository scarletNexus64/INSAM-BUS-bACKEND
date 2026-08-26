<?php

namespace Tests\Feature;

use App\Enums\SensParcours;
use App\Events\PositionBusMiseAJour;
use App\Models\Affectation;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\Etudiant;
use App\Models\Ligne;
use App\Services\PointageService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Suivi du bus en direct cote etudiant (3.1). */
class SuiviApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_le_catalogue_des_points_de_ramassage_est_public(): void
    {
        $this->getJson('/api/points-ramassage')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'nom', 'adresse', 'type', 'latitude', 'longitude']],
            ])
            // Un campus n'est jamais propose comme point de ramassage.
            ->assertJsonMissing(['type' => 'campus']);
    }

    public function test_le_catalogue_des_parcours_est_public(): void
    {
        $this->getJson('/api/parcours')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'sens', 'etapes' => [['ordre', 'lieu' => ['id', 'nom']]]]],
            ]);
    }

    public function test_l_etudiant_suit_le_bus_de_sa_ligne_avec_une_estimation(): void
    {
        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $arret = $ligne->parcoursAller()->lieuDepart();

        // L'etudiant declare le point de ramassage desservi par ce parcours.
        $etudiant = Etudiant::with('user')->first();
        $etudiant->update(['lieu_ramassage_id' => $arret->id]);

        $affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => Chauffeur::first()->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 4,
            'statut' => 'planifiee',
        ]);

        // Le chauffeur demarre son service : une position est diffusee.
        app(PointageService::class)->demarrerService(
            $affectation,
            $arret->latitude,
            $arret->longitude,
            SensParcours::Aller,
        );

        Sanctum::actingAs($etudiant->user);

        $this->getJson('/api/etudiant/mon-bus')
            ->assertOk()
            ->assertJsonStructure([
                'tournee', 'position' => ['latitude', 'longitude'],
                'estimation_arrivee' => ['distance_metres', 'minutes_estimees', 'heure_estimee'],
                'canal_temps_reel',
            ]);
    }

    public function test_sans_bus_en_circulation_la_reponse_reste_explicite(): void
    {
        $etudiant = Etudiant::with('user')->first();
        Sanctum::actingAs($etudiant->user);

        $this->getJson('/api/etudiant/mon-bus')
            ->assertOk()
            ->assertJsonPath('tournee', null);
    }

    public function test_la_remontee_de_position_diffuse_un_evenement_temps_reel(): void
    {
        Event::fake([PositionBusMiseAJour::class]);

        $ligne = Ligne::with('parcours.etapes.lieu')->first();
        $arret = $ligne->parcoursAller()->lieuDepart();
        $chauffeur = Chauffeur::with('user')->first();

        $affectation = Affectation::create([
            'bus_id' => Bus::first()->id,
            'chauffeur_id' => $chauffeur->id,
            'ligne_id' => $ligne->id,
            'date_service' => today(),
            'tours_prevus' => 4,
            'statut' => 'planifiee',
        ]);

        Sanctum::actingAs($chauffeur->user);

        $id = $this->postJson('/api/chauffeur/tournees/demarrer', [
            'latitude' => $arret->latitude, 'longitude' => $arret->longitude,
        ])->json('tournee.id');

        $this->postJson("/api/chauffeur/tournees/{$id}/position", [
            'latitude' => $arret->latitude + 0.001,
            'longitude' => $arret->longitude,
            'vitesse_kmh' => 35,
        ])->assertStatus(202);

        Event::assertDispatched(PositionBusMiseAJour::class);
    }

    public function test_un_chauffeur_n_accede_pas_aux_routes_etudiant(): void
    {
        Sanctum::actingAs(Chauffeur::with('user')->first()->user);

        $this->getJson('/api/etudiant/mon-bus')->assertForbidden();
    }
}

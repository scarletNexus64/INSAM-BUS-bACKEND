<?php

namespace Tests\Feature;

use App\Enums\TypeLieu;
use App\Models\Etudiant;
use App\Models\Lieu;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Changement du point de ramassage habituel (3.1). */
class PointRamassageTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_l_etudiant_change_son_point_de_ramassage(): void
    {
        $etudiant = Etudiant::with('user')->first();
        Sanctum::actingAs($etudiant->user);

        $nouveau = Lieu::where('type', TypeLieu::Ramassage)
            ->where('actif', true)
            ->where('id', '!=', $etudiant->lieu_ramassage_id)
            ->first();

        $this->putJson('/api/etudiant/point-ramassage', [
            'lieu_ramassage_id' => $nouveau->id,
        ])
            ->assertOk()
            // Sans ce drapeau, l'application renverrait l'etudiant vers la
            // completion de profil apres un simple changement d'arret.
            ->assertJsonPath('profil_complet', true);

        $this->assertSame($nouveau->id, $etudiant->refresh()->lieu_ramassage_id);
    }

    public function test_un_campus_ne_peut_pas_servir_de_point_de_ramassage(): void
    {
        $etudiant = Etudiant::with('user')->first();
        Sanctum::actingAs($etudiant->user);

        $campus = Lieu::where('type', TypeLieu::Campus)->first();

        if (! $campus) {
            $this->markTestSkipped('Aucun campus en base.');
        }

        $this->putJson('/api/etudiant/point-ramassage', [
            'lieu_ramassage_id' => $campus->id,
        ])->assertStatus(422)->assertJsonValidationErrors('lieu_ramassage_id');
    }

    public function test_le_changement_n_exige_pas_de_ressaisir_l_identite(): void
    {
        $etudiant = Etudiant::with('user')->first();
        $nomAvant = $etudiant->user->nom;
        Sanctum::actingAs($etudiant->user);

        $nouveau = Lieu::where('type', TypeLieu::Ramassage)
            ->where('actif', true)
            ->where('id', '!=', $etudiant->lieu_ramassage_id)
            ->first();

        // Seul l'arret est transmis : l'identite doit rester intacte.
        $this->putJson('/api/etudiant/point-ramassage', [
            'lieu_ramassage_id' => $nouveau->id,
        ])->assertOk();

        $this->assertSame($nomAvant, $etudiant->refresh()->user->nom);
    }
}

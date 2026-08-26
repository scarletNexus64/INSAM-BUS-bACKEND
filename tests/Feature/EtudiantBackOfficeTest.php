<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Enums\TypeLieu;
use App\Filament\Resources\EtudiantResource\Pages\ListEtudiants;
use App\Models\Etudiant;
use App\Models\Lieu;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Fiche etudiant du back-office : le point de ramassage doit y figurer. */
class EtudiantBackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('role', RoleUtilisateur::Admin)->firstOrFail());
    }

    public function test_le_point_de_ramassage_apparait_dans_la_liste(): void
    {
        $lieu = Lieu::where('type', TypeLieu::Ramassage)->firstOrFail();

        $etudiant = Etudiant::firstOrFail();
        $etudiant->update(['lieu_ramassage_id' => $lieu->id]);

        Livewire::test(ListEtudiants::class)
            ->assertCanSeeTableRecords([$etudiant])
            ->assertSee($lieu->nom);
    }

    public function test_un_etudiant_sans_point_de_ramassage_est_signale(): void
    {
        $etudiant = Etudiant::firstOrFail();
        $etudiant->update(['lieu_ramassage_id' => null]);

        Livewire::test(ListEtudiants::class)
            ->assertSee('Non renseigné');
    }
}

<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Filament\Widgets\CarteSupervision;
use App\Filament\Widgets\RegulationFlotte;
use App\Filament\Widgets\StatistiquesFlotte;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Verifie que le back-office se rend correctement pour un administrateur. */
class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    /** Le back-office s'appuie sur les referentiels et les comptes de demarrage. */
    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('role', RoleUtilisateur::Admin)->firstOrFail();
    }

    public function test_le_tableau_de_bord_se_rend(): void
    {
        $this->actingAs($this->admin())->get('/admin')->assertOk();
    }

    /** Les widgets sont montes en differe par Livewire : on les rend individuellement. */
    public function test_les_widgets_de_supervision_se_rendent(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(StatistiquesFlotte::class)
            ->assertOk()
            ->assertSee('Bus en circulation')
            ->assertSee('Pannes ouvertes')
            ->assertSee('Anomalies à arbitrer');

        Livewire::test(RegulationFlotte::class)
            ->assertOk()
            ->assertSee('Étudiants inscrits');

        Livewire::test(CarteSupervision::class)->assertOk();
    }

    public function test_les_pages_de_ressources_se_rendent(): void
    {
        $pages = [
            '/admin/lignes', '/admin/buses', '/admin/chauffeurs', '/admin/etudiants',
            '/admin/affectations', '/admin/tournees', '/admin/pannes',
            '/admin/mission-secours', '/admin/abonnements', '/admin/primes',
            '/admin/cloture-paies', '/admin/transaction-kpays',
            '/admin/tarifs', '/admin/bareme-primes', '/admin/users',
            '/admin/configuration-kpay',
        ];

        foreach ($pages as $page) {
            $this->actingAs($this->admin())->get($page)->assertOk();
        }
    }

    public function test_un_gestionnaire_n_accede_pas_a_la_configuration_kpay(): void
    {
        $gestionnaire = User::where('role', RoleUtilisateur::Gestionnaire)->firstOrFail();

        $this->actingAs($gestionnaire)->get('/admin/configuration-kpay')->assertForbidden();
        $this->actingAs($gestionnaire)->get('/admin/users')->assertForbidden();

        // Le gestionnaire garde en revanche la main sur l'exploitation.
        $this->actingAs($gestionnaire)->get('/admin/affectations')->assertOk();
    }

    public function test_un_chauffeur_n_accede_pas_au_back_office(): void
    {
        $chauffeur = User::where('role', RoleUtilisateur::Chauffeur)->firstOrFail();

        $this->actingAs($chauffeur)->get('/admin')->assertForbidden();
    }
}

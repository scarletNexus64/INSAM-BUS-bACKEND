<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Feuille de style maison : démarcation de l'aside et adaptations mobiles. */
class ApparenceTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_la_feuille_de_style_est_publiee(): void
    {
        $this->assertFileExists(public_path('css/insam-admin.css'));
    }

    public function test_elle_est_injectee_sur_la_connexion_et_le_dashboard(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('insam-admin.css', false);

        $admin = User::where('role', RoleUtilisateur::Admin)->firstOrFail();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('insam-admin.css', false);
    }

    public function test_elle_couvre_les_points_de_rupture_attendus(): void
    {
        $css = file_get_contents(public_path('css/insam-admin.css'));

        // Tablette, téléphone et écrans tactiles.
        $this->assertStringContainsString('max-width: 1024px', $css);
        $this->assertStringContainsString('max-width: 640px', $css);
        $this->assertStringContainsString('pointer: coarse', $css);
    }

    public function test_elle_demarque_la_barre_laterale(): void
    {
        $css = file_get_contents(public_path('css/insam-admin.css'));

        $this->assertStringContainsString('.fi-sidebar', $css);
        $this->assertStringContainsString('border-right', $css);
        // Les groupes de navigation doivent être séparés par un filet.
        $this->assertStringContainsString('.fi-sidebar-group + .fi-sidebar-group', $css);
    }

    public function test_la_carte_porte_la_classe_responsive(): void
    {
        $vue = file_get_contents(resource_path('views/filament/widgets/carte-supervision.blade.php'));

        $this->assertStringContainsString('insam-carte', $vue);
    }

    /**
     * Les scripts de la carte doivent être servis comme assets du panel :
     * un widget chargé en différé ne voit pas ses @push('scripts') atteindre
     * la page, et la carte resterait alors vide.
     */
    public function test_les_assets_de_la_carte_sont_charges_par_le_panel(): void
    {
        $admin = User::where('role', RoleUtilisateur::Admin)->firstOrFail();
        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('leaflet.css', $html);
        $this->assertStringContainsString('leaflet.js', $html);
        $this->assertStringContainsString('insam-carte.js', $html);

        // Leaflet doit être évalué avant le script qui l'utilise.
        $this->assertLessThan(
            strpos($html, 'insam-carte.js'),
            strpos($html, 'leaflet.js'),
        );
    }

    public function test_le_script_de_la_carte_expose_sa_fonction_et_gere_le_redimensionnement(): void
    {
        $js = file_get_contents(public_path('js/insam-carte.js'));

        // Alpine évalue x-data dans son propre contexte : la fonction doit être globale.
        $this->assertStringContainsString('window.carteSupervision', $js);

        // Sans invalidateSize, une rotation d'écran laisse des tuiles grises.
        $this->assertStringContainsString('invalidateSize', $js);
        $this->assertStringContainsString('orientationchange', $js);
    }

    /** Une seule balise viewport, sinon le comportement mobile devient imprévisible. */
    public function test_le_viewport_est_unique(): void
    {
        $admin = User::where('role', RoleUtilisateur::Admin)->firstOrFail();
        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'name="viewport"'));
        $this->assertStringContainsString('width=device-width', $html);
    }
}

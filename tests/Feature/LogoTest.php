<?php

namespace Tests\Feature;

use App\Enums\RoleUtilisateur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le logo INSAM BUS doit apparaître sur la connexion et dans le back-office. */
class LogoTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = \Database\Seeders\DatabaseSeeder::class;

    protected bool $seed = true;

    public function test_le_fichier_du_logo_est_publie(): void
    {
        $this->assertFileExists(public_path('logo.png'));
    }

    public function test_le_logo_apparait_sur_l_ecran_de_connexion(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('logo.png', false);
    }

    public function test_le_logo_apparait_dans_le_back_office(): void
    {
        $admin = User::where('role', RoleUtilisateur::Admin)->firstOrFail();

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('logo.png', false);
    }

    public function test_le_logo_sert_aussi_de_favicon(): void
    {
        $reponse = $this->get('/admin/login')->assertOk();

        $this->assertMatchesRegularExpression(
            '/<link[^>]+rel="icon"[^>]+logo\.png/',
            $reponse->getContent(),
        );
    }
}

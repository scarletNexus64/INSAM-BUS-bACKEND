<?php

namespace Tests\Feature;

use App\Jobs\EnvoyerPush;
use App\Models\Appareil;
use App\Models\Bus;
use App\Models\Chauffeur;
use App\Models\NotificationApp;
use App\Models\User;
use App\Services\SecoursService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Boite de notifications et enregistrement des appareils pour le push. */
class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = DatabaseSeeder::class;

    protected bool $seed = true;

    private function utilisateur(): User
    {
        $user = User::first();
        Sanctum::actingAs($user);

        return $user;
    }

    private function alerte(User $user, ?string $lueLe = null): NotificationApp
    {
        return NotificationApp::create([
            'user_id' => $user->id,
            'type' => 'depart_bus',
            'titre' => 'Votre bus est en route',
            'message' => 'Le bus vient de partir.',
            'donnees' => ['tournee_id' => 1],
            'lue_le' => $lueLe,
        ]);
    }

    public function test_l_utilisateur_liste_ses_notifications(): void
    {
        $user = $this->utilisateur();
        $this->alerte($user);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'type', 'titre', 'message']]])
            ->assertJsonCount(1, 'data');
    }

    public function test_l_utilisateur_supprime_une_notification(): void
    {
        $user = $this->utilisateur();
        $alerte = $this->alerte($user);

        $this->deleteJson("/api/notifications/{$alerte->id}")->assertOk();

        $this->assertDatabaseMissing('notifications_app', ['id' => $alerte->id]);
    }

    public function test_une_notification_d_autrui_ne_peut_pas_etre_supprimee(): void
    {
        $this->utilisateur();

        $autre = User::where('id', '!=', User::first()->id)->firstOrFail();
        $alerte = $this->alerte($autre);

        $this->deleteJson("/api/notifications/{$alerte->id}")->assertForbidden();

        $this->assertDatabaseHas('notifications_app', ['id' => $alerte->id]);
    }

    public function test_l_utilisateur_vide_sa_boite_sans_toucher_a_celle_des_autres(): void
    {
        $user = $this->utilisateur();
        $this->alerte($user);
        $this->alerte($user);

        $autre = User::where('id', '!=', $user->id)->firstOrFail();
        $conservee = $this->alerte($autre);

        $this->deleteJson('/api/notifications/tout')
            ->assertOk()
            ->assertJsonPath('supprimees', 2);

        $this->assertSame(0, NotificationApp::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('notifications_app', ['id' => $conservee->id]);
    }

    public function test_l_utilisateur_marque_une_notification_lue_puis_toutes(): void
    {
        $user = $this->utilisateur();
        $premiere = $this->alerte($user);
        $this->alerte($user);

        $this->postJson("/api/notifications/{$premiere->id}/lire")
            ->assertOk()
            ->assertJsonPath('notification.lue', true);

        $this->getJson('/api/notifications/non-lues')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->postJson('/api/notifications/tout-lire')->assertOk();

        $this->getJson('/api/notifications/non-lues')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_l_appareil_s_enregistre_puis_se_detache(): void
    {
        $user = $this->utilisateur();

        $this->postJson('/api/appareils', [
            'token_fcm' => 'jeton-appareil-a',
            'plateforme' => 'android',
        ])->assertOk();

        $this->assertDatabaseHas('appareils', [
            'user_id' => $user->id,
            'token_fcm' => 'jeton-appareil-a',
        ]);

        $this->deleteJson('/api/appareils', ['token_fcm' => 'jeton-appareil-a'])
            ->assertOk();

        $this->assertDatabaseMissing('appareils', ['token_fcm' => 'jeton-appareil-a']);
    }

    public function test_un_jeton_deja_connu_change_de_proprietaire(): void
    {
        $premier = User::first();
        $second = User::where('id', '!=', $premier->id)->firstOrFail();

        Sanctum::actingAs($premier);
        $this->postJson('/api/appareils', ['token_fcm' => 'jeton-partage'])->assertOk();

        // Un autre compte se connecte sur le meme telephone : le jeton le
        // suit, sinon l'ancien utilisateur recevrait ses alertes.
        Sanctum::actingAs($second);
        $this->postJson('/api/appareils', ['token_fcm' => 'jeton-partage'])->assertOk();

        $this->assertSame(1, Appareil::where('token_fcm', 'jeton-partage')->count());
        $this->assertDatabaseHas('appareils', [
            'token_fcm' => 'jeton-partage',
            'user_id' => $second->id,
        ]);
    }

    public function test_un_jeton_orphelin_se_detache_depuis_le_compte_suivant(): void
    {
        $premier = User::first();
        $second = User::where('id', '!=', $premier->id)->firstOrFail();

        // Le premier compte s'est deconnecte hors ligne : son jeton est
        // reste attache cote serveur.
        Appareil::create([
            'user_id' => $premier->id,
            'token_fcm' => 'jeton-orphelin',
            'plateforme' => 'android',
        ]);

        // Le second se connecte sur le meme telephone et rattrape le
        // detachement laisse en souffrance.
        Sanctum::actingAs($second);

        $this->deleteJson('/api/appareils', ['token_fcm' => 'jeton-orphelin'])
            ->assertOk();

        $this->assertDatabaseMissing('appareils', ['token_fcm' => 'jeton-orphelin']);
    }

    public function test_une_alerte_metier_met_un_push_en_file(): void
    {
        Queue::fake();

        // Chemin reel : une panne declaree alerte les gestionnaires, et
        // chaque alerte enregistree doit partir en push.
        app(SecoursService::class)->declarerPanne(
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

        $alertes = NotificationApp::where('type', 'panne')->pluck('id');

        $this->assertNotEmpty($alertes, 'La panne doit produire au moins une alerte.');

        Queue::assertPushed(
            EnvoyerPush::class,
            fn ($job) => $alertes->contains($job->notificationId),
        );
    }
}

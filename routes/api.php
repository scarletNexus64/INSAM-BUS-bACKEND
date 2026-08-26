<?php

use App\Http\Controllers\Api\AbonnementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\KpayWebhookController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PointageController;
use App\Http\Controllers\Api\PrimeController;
use App\Http\Controllers\Api\SecoursController;
use App\Http\Controllers\Api\SuiviController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API INSAM BUS
|--------------------------------------------------------------------------
| Consommee par les applications mobiles Flutter (etudiant et chauffeur).
| Le back-office de regulation est servi par le panel Filament sur /admin.
*/

// --- Acces public ---------------------------------------------------------

Route::post('inscription', [AuthController::class, 'inscription']);
Route::post('connexion', [AuthController::class, 'connexion']);

// Catalogue des lignes, necessaire au choix du point de ramassage a l'inscription.
Route::get('lignes', [SuiviController::class, 'lignes']);
Route::get('tarifs', [AbonnementController::class, 'tarifs']);

// Notifications KPay : authentifiees par signature HMAC, pas par token Sanctum.
Route::post('webhooks/kpay', KpayWebhookController::class);

Route::middleware('auth:sanctum')->group(function () {

    // --- Commun ----------------------------------------------------------

    Route::get('profil', [AuthController::class, 'profil']);
    Route::post('deconnexion', [AuthController::class, 'deconnexion']);

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('non-lues', [NotificationController::class, 'nonLues']);
        Route::post('tout-lire', [NotificationController::class, 'toutMarquerLu']);
        Route::post('{notification}/lire', [NotificationController::class, 'marquerLue']);
    });

    // --- Espace etudiant (3.1) -------------------------------------------

    Route::middleware('role:etudiant')->prefix('etudiant')->group(function () {
        Route::get('mon-bus', [SuiviController::class, 'monBus']);
        Route::get('mes-trajets', [SuiviController::class, 'mesTrajets']);

        Route::get('abonnements', [AbonnementController::class, 'index']);
        Route::post('abonnements', [AbonnementController::class, 'store']);
        Route::get('abonnements/actif', [AbonnementController::class, 'actif']);
        Route::post('abonnements/{abonnement}/paiement', [AbonnementController::class, 'confirmerPaiement']);

        // Paiement Mobile Money via KPay : push USSD sur le telephone de l'etudiant.
        Route::post('abonnements/{abonnement}/payer', [AbonnementController::class, 'payerParMobileMoney']);
        Route::get('abonnements/{abonnement}/statut-paiement', [AbonnementController::class, 'statutPaiement']);
    });

    // --- Espace chauffeur (3.2 et 3.3) -----------------------------------

    Route::middleware('role:chauffeur')->prefix('chauffeur')->group(function () {

        Route::get('service-du-jour', [PointageController::class, 'serviceDuJour']);

        // Cycle de pointage sequentiel des tours.
        Route::post('tournees/demarrer', [PointageController::class, 'demarrer']);
        Route::post('tournees/{tournee}/arrivee-point', [PointageController::class, 'arriverAuPoint']);
        Route::post('tournees/{tournee}/effectif', [PointageController::class, 'saisirEffectif']);
        Route::post('tournees/{tournee}/depart', [PointageController::class, 'partir']);
        Route::post('tournees/{tournee}/terminer', [PointageController::class, 'terminer']);
        Route::post('tournees/{tournee}/position', [PointageController::class, 'remonterPosition']);

        // Pannes et missions de secours.
        Route::post('pannes', [SecoursController::class, 'declarerPanne']);
        Route::get('missions', [SecoursController::class, 'mesMissions']);
        Route::post('missions/{mission}/accepter', [SecoursController::class, 'accepter']);
        Route::post('missions/{mission}/demarrer', [SecoursController::class, 'demarrer']);
        Route::post('missions/{mission}/terminer', [SecoursController::class, 'terminer']);

        // Cagnotte et historique des primes.
        Route::get('cagnotte', [PrimeController::class, 'cagnotte']);
        Route::get('primes', [PrimeController::class, 'historique']);
    });
});

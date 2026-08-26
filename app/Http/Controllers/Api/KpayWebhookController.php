<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TransactionKpay;
use App\Models\WebhookKpay;
use App\Services\Kpay\KpayConfig;
use App\Services\Kpay\KpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Reception des notifications KPay (source d'autorite du statut final).
 *
 * La signature est un HMAC-SHA256 calcule sur le corps BRUT recu : il ne faut
 * donc jamais re-serialiser le JSON avant de la verifier.
 */
class KpayWebhookController extends Controller
{
    public function __construct(
        private readonly KpayService $kpay,
        private readonly KpayConfig $config,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $corpsBrut = $request->getContent();
        $signature = $request->header('X-KPAY-Signature');
        $evenement = $request->header('X-KPAY-Event') ?? $request->input('event', 'inconnu');

        $charge = json_decode($corpsBrut, true) ?? [];
        $signatureValide = $this->verifierSignature($corpsBrut, $signature);

        $journal = WebhookKpay::create([
            'evenement' => $evenement,
            'kpay_id' => $charge['paymentId'] ?? null,
            'external_id' => $charge['externalId'] ?? null,
            'statut' => $charge['status'] ?? null,
            'charge_utile' => $charge,
            'signature_valide' => $signatureValide,
            'recu_le' => now(),
        ]);

        if (! $signatureValide) {
            Log::warning('KPay : signature de webhook invalide', ['evenement' => $evenement]);

            $journal->update(['erreur_traitement' => 'Signature invalide.']);

            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        try {
            $this->traiter($charge, $journal);
        } catch (\Throwable $e) {
            Log::error('KPay : échec du traitement du webhook', [
                'evenement' => $evenement,
                'erreur' => $e->getMessage(),
            ]);

            $journal->update(['erreur_traitement' => $e->getMessage()]);

            // On repond 200 : un 5xx declencherait un reessai sur une erreur qui nous est propre.
            return response()->json(['message' => 'Reçu.']);
        }

        return response()->json(['message' => 'Reçu.']);
    }

    private function traiter(array $charge, WebhookKpay $journal): void
    {
        $statut = $charge['status'] ?? null;

        // Seuls les statuts terminaux engagent une decision metier.
        if (! in_array($statut, ['COMPLETED', 'FAILED', 'CANCELLED'], true)) {
            $journal->update(['traite' => true]);

            return;
        }

        $transaction = TransactionKpay::query()
            ->when($charge['externalId'] ?? null, fn ($q, $id) => $q->where('external_id', $id))
            ->when(
                ! ($charge['externalId'] ?? null) && ($charge['paymentId'] ?? null),
                fn ($q) => $q->where('kpay_id', $charge['paymentId']),
            )
            ->first();

        if (! $transaction) {
            $journal->update([
                'traite' => true,
                'erreur_traitement' => 'Transaction locale introuvable.',
            ]);

            return;
        }

        // Un meme evenement peut arriver plusieurs fois : ne rien rejouer si deja terminal.
        if ($transaction->statut === $statut) {
            $journal->update(['traite' => true]);

            return;
        }

        $this->kpay->appliquerStatut($transaction, $statut, $charge);

        $journal->update(['traite' => true]);
    }

    /** Comparaison en temps constant du HMAC-SHA256 sur le corps brut. */
    private function verifierSignature(string $corpsBrut, ?string $signature): bool
    {
        $secret = $this->config->secretWebhook();

        if (blank($secret) || blank($signature)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $corpsBrut, $secret), $signature);
    }
}

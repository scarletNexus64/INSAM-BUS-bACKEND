<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Rejet d'un code a usage unique : expire, deja utilise, ou incorrect. */
class OtpInvalideException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $raison = 'code_invalide',
        public readonly int $statutHttp = 422,
    ) {
        parent::__construct($message);
    }

    /** Aucun code n'a ete demande, ou le dernier a expire. */
    public static function expire(): self
    {
        return new self(
            'Ce code a expiré. Demande un nouveau code.',
            'code_expire',
        );
    }

    /** Le code saisi ne correspond pas a celui envoye. */
    public static function incorrect(int $tentativesRestantes): self
    {
        return new self(
            $tentativesRestantes > 0
                ? "Code incorrect. Il te reste {$tentativesRestantes} tentative"
                    .($tentativesRestantes > 1 ? 's' : '').'.'
                : 'Code incorrect. Demande un nouveau code.',
            'code_incorrect',
        );
    }

    /** Trop de codes demandes en peu de temps depuis la meme adresse. */
    public static function tropDeDemandes(int $secondes): self
    {
        return new self(
            "Trop de demandes. Réessaie dans {$secondes} seconde"
                .($secondes > 1 ? 's' : '').'.',
            'trop_de_demandes',
            429,
        );
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'raison' => $this->raison,
        ], $this->statutHttp);
    }
}

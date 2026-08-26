<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Refus de validation d'un embarquement : QR illisible, pass absent,
 * expire ou epuise. Le message est destine a l'ecran du chauffeur.
 */
class BilletterieException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $raison = 'refus',
        public readonly array $contexte = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'raison' => $this->raison,
            'contexte' => $this->contexte,
        ], 422);
    }
}

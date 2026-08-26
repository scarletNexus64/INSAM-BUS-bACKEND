<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Rejet d'un pointage : sequence rompue, hors zone, ou donnee manquante. */
class PointageInvalideException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $raison = 'pointage_invalide',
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

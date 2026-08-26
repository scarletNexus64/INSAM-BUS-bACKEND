<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** Refus d'une operation sur le wallet : solde insuffisant, retrait en cours. */
class WalletException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $raison = 'wallet_refus',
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

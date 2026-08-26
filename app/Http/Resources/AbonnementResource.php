<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AbonnementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date_debut' => $this->date_debut?->toDateString(),
            'date_fin' => $this->date_fin?->toDateString(),
            'montant_paye_fcfa' => $this->montant_paye_fcfa,
            'trajets_restants' => $this->trajets_restants,
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->libelle(),
            'moyen_paiement' => $this->moyen_paiement,
            'reference_paiement' => $this->reference_paiement,
            'paye_le' => $this->paye_le?->toIso8601String(),
            'tarif' => new TarifResource($this->whenLoaded('tarif')),
        ];
    }
}

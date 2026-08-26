<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EtudiantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'matricule_insam' => $this->matricule_insam,
            'ligne' => new LigneResource($this->whenLoaded('ligne')),
            'arret' => new ArretResource($this->whenLoaded('arret')),
        ];
    }
}

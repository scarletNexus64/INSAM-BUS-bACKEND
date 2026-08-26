<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'prenom' => $this->prenom,
            'nom_complet' => $this->nom_complet,
            'telephone' => $this->telephone,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_libelle' => $this->role->libelle(),
            'actif' => $this->actif,
            'etudiant' => new EtudiantResource($this->whenLoaded('etudiant')),
            'chauffeur' => new ChauffeurResource($this->whenLoaded('chauffeur')),
        ];
    }
}

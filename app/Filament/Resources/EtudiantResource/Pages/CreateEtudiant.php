<?php

namespace App\Filament\Resources\EtudiantResource\Pages;

use App\Enums\RoleUtilisateur;
use App\Filament\Resources\EtudiantResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateEtudiant extends CreateRecord
{
    protected static string $resource = EtudiantResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $donneesUser = $data['user'] ?? [];

            $user = User::create([
                'nom' => $donneesUser['nom'],
                'prenom' => $donneesUser['prenom'] ?? null,
                'telephone' => $donneesUser['telephone'],
                // Mot de passe provisoire : l'etudiant le reinitialise depuis l'app mobile.
                'password' => Str::password(10),
                'role' => RoleUtilisateur::Etudiant,
                'actif' => $donneesUser['actif'] ?? true,
            ]);

            unset($data['user']);

            return $user->etudiant()->create($data);
        });
    }
}

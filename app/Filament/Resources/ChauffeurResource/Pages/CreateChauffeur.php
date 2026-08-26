<?php

namespace App\Filament\Resources\ChauffeurResource\Pages;

use App\Enums\RoleUtilisateur;
use App\Filament\Resources\ChauffeurResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateChauffeur extends CreateRecord
{
    protected static string $resource = ChauffeurResource::class;

    /** Cree le compte utilisateur puis le profil chauffeur rattache. */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $donneesUser = $data['user'] ?? [];

            $user = User::create([
                'nom' => $donneesUser['nom'],
                'prenom' => $donneesUser['prenom'] ?? null,
                'telephone' => $donneesUser['telephone'],
                'password' => $donneesUser['password'],
                'role' => RoleUtilisateur::Chauffeur,
                'actif' => $donneesUser['actif'] ?? true,
            ]);

            unset($data['user']);

            return $user->chauffeur()->create($data);
        });
    }
}

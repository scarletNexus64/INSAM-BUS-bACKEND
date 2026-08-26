<?php

namespace App\Filament\Resources\ChauffeurResource\Pages;

use App\Filament\Resources\ChauffeurResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditChauffeur extends EditRecord
{
    protected static string $resource = ChauffeurResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /** Alimente le formulaire avec les champs du compte utilisateur lie. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->getRecord()->user;

        $data['user'] = [
            'nom' => $user?->nom,
            'prenom' => $user?->prenom,
            'telephone' => $user?->telephone,
            'actif' => $user?->actif,
            'password' => null,
        ];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $donneesUser = $data['user'] ?? [];
            unset($data['user']);

            if ($record->user) {
                $miseAJour = [
                    'nom' => $donneesUser['nom'] ?? $record->user->nom,
                    'prenom' => $donneesUser['prenom'] ?? null,
                    'telephone' => $donneesUser['telephone'] ?? $record->user->telephone,
                    'actif' => $donneesUser['actif'] ?? $record->user->actif,
                ];

                // Le mot de passe n'est ecrase que s'il a ete saisi.
                if (filled($donneesUser['password'] ?? null)) {
                    $miseAJour['password'] = $donneesUser['password'];
                }

                $record->user->update($miseAJour);
            }

            $record->update($data);

            return $record;
        });
    }
}

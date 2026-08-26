<?php

namespace App\Filament\Resources\EtudiantResource\Pages;

use App\Filament\Resources\EtudiantResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditEtudiant extends EditRecord
{
    protected static string $resource = EtudiantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->getRecord()->user;

        $data['user'] = [
            'nom' => $user?->nom,
            'prenom' => $user?->prenom,
            'telephone' => $user?->telephone,
            'actif' => $user?->actif,
        ];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $donneesUser = $data['user'] ?? [];
            unset($data['user']);

            $record->user?->update([
                'nom' => $donneesUser['nom'] ?? $record->user->nom,
                'prenom' => $donneesUser['prenom'] ?? null,
                'telephone' => $donneesUser['telephone'] ?? $record->user->telephone,
                'actif' => $donneesUser['actif'] ?? $record->user->actif,
            ]);

            $record->update($data);

            return $record;
        });
    }
}

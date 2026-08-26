<?php

namespace App\Filament\Resources\LigneResource\Pages;

use App\Filament\Resources\LigneResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListLignes extends ListRecords
{
    protected static string $resource = LigneResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

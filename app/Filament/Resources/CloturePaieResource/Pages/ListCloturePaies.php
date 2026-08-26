<?php

namespace App\Filament\Resources\CloturePaieResource\Pages;

use App\Filament\Resources\CloturePaieResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCloturePaies extends ListRecords
{
    protected static string $resource = CloturePaieResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

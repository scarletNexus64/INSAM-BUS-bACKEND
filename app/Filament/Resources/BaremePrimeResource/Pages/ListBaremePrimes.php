<?php

namespace App\Filament\Resources\BaremePrimeResource\Pages;

use App\Filament\Resources\BaremePrimeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListBaremePrimes extends ListRecords
{
    protected static string $resource = BaremePrimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

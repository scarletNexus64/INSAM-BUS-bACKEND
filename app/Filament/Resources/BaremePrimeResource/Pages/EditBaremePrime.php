<?php

namespace App\Filament\Resources\BaremePrimeResource\Pages;

use App\Filament\Resources\BaremePrimeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBaremePrime extends EditRecord
{
    protected static string $resource = BaremePrimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

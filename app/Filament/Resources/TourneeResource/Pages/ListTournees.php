<?php

namespace App\Filament\Resources\TourneeResource\Pages;

use App\Filament\Resources\TourneeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTournees extends ListRecords
{
    protected static string $resource = TourneeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

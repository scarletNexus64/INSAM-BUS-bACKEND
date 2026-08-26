<?php

namespace App\Filament\Resources\MissionSecoursResource\Pages;

use App\Filament\Resources\MissionSecoursResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMissionSecours extends ListRecords
{
    protected static string $resource = MissionSecoursResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

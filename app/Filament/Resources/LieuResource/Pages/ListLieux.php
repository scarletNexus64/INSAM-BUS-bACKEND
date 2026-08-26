<?php

namespace App\Filament\Resources\LieuResource\Pages;

use App\Filament\Resources\LieuResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListLieux extends ListRecords
{
    protected static string $resource = LieuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}

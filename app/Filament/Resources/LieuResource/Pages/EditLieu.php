<?php

namespace App\Filament\Resources\LieuResource\Pages;

use App\Filament\Resources\LieuResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditLieu extends EditRecord
{
    protected static string $resource = LieuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}

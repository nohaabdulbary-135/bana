<?php

namespace App\Filament\Resources\LensAddons\Pages;

use App\Filament\Resources\LensAddons\LensAddonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLensAddons extends ListRecords
{
    protected static string $resource = LensAddonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

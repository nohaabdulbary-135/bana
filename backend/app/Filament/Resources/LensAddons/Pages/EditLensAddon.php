<?php

namespace App\Filament\Resources\LensAddons\Pages;

use App\Filament\Resources\LensAddons\LensAddonResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLensAddon extends EditRecord
{
    protected static string $resource = LensAddonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

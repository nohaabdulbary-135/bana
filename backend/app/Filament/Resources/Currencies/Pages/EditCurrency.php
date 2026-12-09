<?php

namespace App\Filament\Resources\Currencies\Pages;

use App\Filament\Resources\Currencies\CurrencyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCurrency extends EditRecord
{
    protected static string $resource = CurrencyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The base currency prices are stored in; switch the base to another currency before removing it.
            DeleteAction::make()->hidden(fn (): bool => $this->getRecord()->is_base),
        ];
    }
}

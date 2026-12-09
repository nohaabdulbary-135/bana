<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // The super role and roles still assigned to staff cannot be removed.
            DeleteAction::make()->hidden(fn (): bool => $this->getRecord()->is_super || $this->getRecord()->users()->exists()),
        ];
    }
}

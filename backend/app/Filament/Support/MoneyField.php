<?php

namespace App\Filament\Support;

use App\Models\Currency;
use Filament\Forms\Components\TextInput;

/**
 * A price field typed in whole currency units but stored in the smallest unit (the base currency).
 */
class MoneyField
{
    public static function make(string $name, string $label): TextInput
    {
        $factor = 10 ** Currency::base()['decimals'];

        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->suffix(Currency::base()['code'])
            ->formatStateUsing(fn (?int $state): int|float|null => $state === null ? null : $state / $factor)
            ->dehydrateStateUsing(fn (int|float|string|null $state): ?int => blank($state) ? null : (int) round((float) $state * $factor));
    }
}

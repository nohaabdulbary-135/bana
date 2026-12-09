<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

/**
 * A name field that fills the slug while creating, plus the matching unique slug field.
 */
class SlugField
{
    public static function source(string $name): TextInput
    {
        return TextInput::make($name)
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                if ($operation === 'create' && blank($get('slug'))) {
                    $set('slug', Str::slug((string) $state));
                }
            });
    }

    public static function slug(): TextInput
    {
        return TextInput::make('slug')
            ->label('المعرّف في الرابط')
            ->helperText('حروف إنجليزية صغيرة وأرقام وشرطات فقط.')
            ->required()
            ->maxLength(255)
            ->alphaDash()
            ->unique(ignoreRecord: true);
    }
}

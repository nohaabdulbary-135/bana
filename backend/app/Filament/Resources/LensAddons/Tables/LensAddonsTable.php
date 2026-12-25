<?php

namespace App\Filament\Resources\LensAddons\Tables;

use App\Models\Currency;
use App\Models\LensAddon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class LensAddonsTable
{
    public static function configure(Table $table): Table
    {
        $factor = 10 ** Currency::base()['decimals'];

        return $table
            ->description('ما يُضاف فوق العدسة: طبقات الحماية والسماكة واللون وصناعة العدسة. سعر كل خيار يُضاف إلى سعر نوع العدسة.')
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('group')->label('المجموعة')->formatStateUsing(fn (string $state): string => LensAddon::GROUPS[$state] ?? $state),
                TextColumn::make('price')
                    ->label('السعر')
                    ->formatStateUsing(fn (int $state): string => number_format($state / $factor).' '.Currency::base()['code']),
                ToggleColumn::make('is_active')->label('مفعّلة'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}

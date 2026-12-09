<?php

namespace App\Filament\Resources\Currencies\Tables;

use App\Models\Currency;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class CurrenciesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('code')->label('الرمز')->searchable(),
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('exchange_rate')->label('سعر الصرف'),
                IconColumn::make('is_base')->label('أساسية')->boolean(),
                ToggleColumn::make('is_active')->label('مفعّلة'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Currency $record): bool => $record->is_base),
            ]);
    }
}

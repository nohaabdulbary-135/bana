<?php

namespace App\Filament\Resources\Branches\Tables;

use App\Models\Branch;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('الفرع')->searchable(),
                TextColumn::make('city')->label('المدينة')->searchable(),
                TextColumn::make('phone')->label('الهاتف'),
                IconColumn::make('allows_pickup')->label('استلام')->boolean(),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Branch $record): bool => $record->stocks()->exists()),
            ]);
    }
}

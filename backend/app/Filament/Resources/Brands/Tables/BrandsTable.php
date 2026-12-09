<?php

namespace App\Filament\Resources\Brands\Tables;

use App\Models\Brand;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class BrandsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('logo_path')->label('الشعار')->disk('public'),
                TextColumn::make('name')->label('الاسم')->description(fn (Brand $record): ?string => $record->tagline)->searchable(),
                TextColumn::make('products_count')->label('المنتجات')->counts('products'),
                ToggleColumn::make('is_active')->label('مفعّلة'),
            ])
            ->recordActions([
                EditAction::make(),
                // Products restrict brand deletion at the database level; only empty brands can go.
                DeleteAction::make()->hidden(fn (Brand $record): bool => $record->products()->exists()),
            ]);
    }
}

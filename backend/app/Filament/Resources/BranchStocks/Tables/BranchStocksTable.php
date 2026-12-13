<?php

namespace App\Filament\Resources\BranchStocks\Tables;

use App\Models\BranchStock;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BranchStocksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'branch']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('variant.product.name')
                    ->label('المنتج')
                    ->description(fn (BranchStock $record): string => "{$record->variant->displayName()} — {$record->variant->sku}")
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('variant', fn (Builder $variant) => $variant
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('color_name', 'like', "%{$search}%")
                        ->orWhereHas('product', fn (Builder $product) => $product->where('name', 'like', "%{$search}%")))),
                TextColumn::make('branch.name')->label('الفرع')->sortable(),
                TextInputColumn::make('quantity')
                    ->label('الكمية')
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0'])
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('الفرع')->relationship('branch', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}

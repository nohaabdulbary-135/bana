<?php

namespace App\Filament\Resources\BranchStocks\Schemas;

use App\Models\ProductVariant;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class BranchStockForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('كمية الصنف في الفرع')
                    ->description('لكل صنف (لون) في كل فرع سطر واحد فقط.')
                    ->columns(3)
                    ->schema([
                        Select::make('product_variant_id')
                            ->label('الصنف')
                            ->relationship('variant', 'sku', fn (Builder $query) => $query->with('product'))
                            ->getOptionLabelFromRecordUsing(fn (ProductVariant $variant): string => "{$variant->product->name} — {$variant->displayName()} ({$variant->sku})")
                            ->searchable(['sku', 'color_name'])
                            ->preload()
                            ->required(),
                        Select::make('branch_id')
                            ->label('الفرع')
                            ->relationship('branch', 'name', fn (Builder $query) => $query
                                ->when(auth()->user()?->restrictedBranchId(), fn (Builder $branches, int $branchId) => $branches->whereKey($branchId)))
                            ->preload()
                            ->required()
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, callable $get): Unique => $rule->where('product_variant_id', $get('product_variant_id')),
                            )
                            ->validationMessages(['unique' => 'هذا الصنف مسجّل في هذا الفرع من قبل، عدّل كميته بدل إضافته مجددًا.']),
                        TextInput::make('quantity')->label('الكمية')->numeric()->integer()->minValue(0)->default(0)->required(),
                    ]),
            ]);
    }
}

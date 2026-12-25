<?php

namespace App\Filament\Resources\Products\Tables;

use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Models\Currency;
use App\Models\Product;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        $factor = 10 ** Currency::base()['decimals'];

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variants', 'categories']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('variants.image_path')
                    ->label('الصور')
                    ->disk('public')
                    ->stacked()
                    ->limit(3),
                TextColumn::make('name')
                    ->label('الاسم')
                    ->description(fn (Product $record): string => ProductForm::SHAPES[$record->shape] ?? '')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('النوع')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Product::KINDS[$state] ?? $state),
                TextColumn::make('brand.name')
                    ->label('الماركة')
                    ->sortable(),
                TextColumn::make('categories.name')
                    ->label('الفئات')
                    ->badge(),
                TextColumn::make('price')
                    ->label('يبدأ من')
                    ->state(fn (Product $record): ?int => $record->variants->min('price'))
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : number_format($state / $factor).' '.Currency::base()['code']),
                TextColumn::make('variants_count')
                    ->label('الأصناف')
                    ->counts('variants'),
                ToggleColumn::make('is_new')->label('جديد'),
                ToggleColumn::make('is_bestseller')->label('عليه طلب'),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('النوع')->options(Product::KINDS),
                SelectFilter::make('brand')->label('الماركة')->relationship('brand', 'name'),
                SelectFilter::make('categories')->label('الفئة')->relationship('categories', 'name'),
                TernaryFilter::make('is_active')->label('مفعّل'),
                Filter::make('sold_out')->label('لون نفد من كل الفروع')->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('variants', fn (Builder $variant) => $variant->soldOut())),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::visibility('show', 'إظهار للعملاء', 'heroicon-o-eye', true),
                    self::visibility('hide', 'إخفاء عن العملاء', 'heroicon-o-eye-slash', false),
                    DeleteBulkAction::make()->authorizeIndividualRecords(fn (Product $record): bool => ! $record->hasOrderHistory()),
                ]),
            ]);
    }

    /** Imported products arrive hidden, so many are switched on (or off) together. */
    private static function visibility(string $name, string $label, string $icon, bool $active): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->requiresConfirmation()
            ->action(fn (Collection $records) => Product::query()->whereKey($records->modelKeys())->update(['is_active' => $active]))
            ->successNotificationTitle('تم الحفظ')
            ->deselectRecordsAfterCompletion();
    }
}

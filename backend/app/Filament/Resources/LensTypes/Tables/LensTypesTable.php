<?php

namespace App\Filament\Resources\LensTypes\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class LensTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->description('العدسة التي تُركّب في النظارة. يختار العميل نوعًا واحدًا، وسعره حسب قوة النظر. العدسات اللاصقة تُضاف من صفحة «المنتجات».')
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('requires_prescription')
                    ->label('الوصفة')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'تحتاج مقاس' : 'بدون مقاس'),
                TextColumn::make('prices_count')->label('شرائح الأسعار')->counts('prices'),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}

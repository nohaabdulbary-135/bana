<?php

namespace App\Filament\Resources\Customers\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الاسم')->placeholder('لم يُدخل اسمه بعد')->searchable(),
                TextColumn::make('phone')->label('الجوال')->searchable()->copyable(),
                TextColumn::make('addresses_count')->label('العناوين')->counts('addresses'),
                TextColumn::make('created_at')->label('تاريخ التسجيل')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ViewAction::make()->label('عرض')]);
    }
}

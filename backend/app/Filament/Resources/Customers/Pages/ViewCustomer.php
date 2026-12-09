<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('بيانات العميل')->schema([
                TextEntry::make('name')->label('الاسم')->placeholder('لم يُدخل اسمه بعد'),
                TextEntry::make('phone')->label('الجوال'),
                TextEntry::make('created_at')->label('تاريخ التسجيل')->dateTime(),
            ])->columns(3),
            Section::make('العناوين')->schema([
                RepeatableEntry::make('addresses')->hiddenLabel()->placeholder('لا توجد عناوين')->schema([
                    TextEntry::make('label')->label('التسمية')->placeholder('-'),
                    TextEntry::make('city')->label('المدينة'),
                    TextEntry::make('district')->label('الحي')->placeholder('-'),
                    TextEntry::make('street')->label('الشارع'),
                    TextEntry::make('is_default')->label('الافتراضي')->formatStateUsing(fn (bool $state): string => $state ? 'نعم' : 'لا'),
                ])->columns(5),
            ]),
        ]);
    }
}

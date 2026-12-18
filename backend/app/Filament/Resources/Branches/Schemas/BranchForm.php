<?php

namespace App\Filament\Resources\Branches\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الفرع')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('اسم الفرع')->required()->maxLength(255),
                        TextInput::make('city')->label('المدينة')->maxLength(255),
                        TextInput::make('address')->label('العنوان')->maxLength(255)->columnSpanFull(),
                        TextInput::make('phone')->label('الهاتف')->tel()->maxLength(255),
                        TextInput::make('working_hours')
                            ->label('أوقات الدوام')
                            ->helperText('نص حر يظهر للعميل، مثل: 9 ص - 10 م.')
                            ->maxLength(255),
                        TextInput::make('latitude')
                            ->label('خط العرض')
                            ->helperText('من خرائط Google: اضغط بزر الفأرة الأيمن على الفرع، وانسخ الرقم الأول.')
                            ->numeric()->minValue(-90)->maxValue(90)->requiredWith('longitude'),
                        TextInput::make('longitude')
                            ->label('خط الطول')
                            ->helperText('الرقم الثاني. يُستخدم لترتيب الفروع حسب قربها من العميل.')
                            ->numeric()->minValue(-180)->maxValue(180)->requiredWith('latitude'),
                        TextInput::make('sort_order')->label('الترتيب')->numeric()->minValue(0)->default(0)->required(),
                        Toggle::make('allows_pickup')
                            ->label('يسمح بالاستلام من الفرع')
                            ->default(true),
                        Toggle::make('is_active')->label('مفعّل')->default(true),
                    ]),
            ]);
    }
}

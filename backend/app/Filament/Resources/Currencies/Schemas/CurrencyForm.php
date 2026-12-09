<?php

namespace App\Filament\Resources\Currencies\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CurrencyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات العملة')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label('الرمز')
                            ->helperText('رمز ISO من 3 أحرف، مثل: SAR أو YER أو USD.')
                            ->required()
                            ->maxLength(8)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (string $state): string => strtoupper($state)),
                        TextInput::make('name')->label('الاسم')->required()->maxLength(255),
                        TextInput::make('decimals')
                            ->label('الخانات العشرية')
                            ->helperText('عدد الخانات بعد الفاصلة (ريال سعودي: 2، ريال يمني: 2). لا تغيّرها بعد إدخال أسعار.')
                            ->numeric()->integer()->minValue(0)->maxValue(4)->default(2)->required(),
                        TextInput::make('exchange_rate')
                            ->label('سعر الصرف')
                            ->helperText('كم وحدة من هذه العملة تساوي وحدة واحدة من العملة الأساسية. للعملة الأساسية اكتب 1.')
                            ->numeric()->minValue(0.000001)->default(1)->required(),
                        TextInput::make('rounding')
                            ->label('التقريب')
                            ->helperText('تُقرَّب الأسعار المحوّلة لأقرب مضاعف لهذا الرقم (مثلًا 100). اكتب 1 لعدم التقريب.')
                            ->numeric()->integer()->minValue(1)->default(1)->required(),
                        TextInput::make('sort_order')->label('الترتيب')->numeric()->minValue(0)->default(0)->required(),
                        Toggle::make('is_base')
                            ->label('العملة الأساسية')
                            ->helperText('الأسعار في الكتالوج تُخزَّن وتُعرض بهذه العملة. اختيارها يلغي الأساسية السابقة.'),
                        Toggle::make('is_active')->label('مفعّلة')->default(true),
                    ]),
            ]);
    }
}

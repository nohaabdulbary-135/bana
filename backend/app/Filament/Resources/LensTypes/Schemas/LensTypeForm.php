<?php

namespace App\Filament\Resources\LensTypes\Schemas;

use App\Filament\Support\MoneyField;
use App\Filament\Support\SlugField;
use App\Models\LensType;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LensTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات نوع العدسة')
                    ->columns(2)
                    ->schema([
                        SlugField::source('name')->label('الاسم')->required()->maxLength(255),
                        SlugField::slug(),
                        Select::make('icon')
                            ->label('الأيقونة')
                            ->helperText('من أيقونات التطبيق.')
                            ->options(LensType::ICONS)
                            ->in(array_keys(LensType::ICONS)),
                        TextInput::make('sort_order')
                            ->label('الترتيب')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Textarea::make('description')
                            ->label('الوصف للعميل')
                            ->rows(2)
                            ->columnSpanFull(),
                        Toggle::make('requires_prescription')
                            ->label('تحتاج وصفة (مقاس)')
                            ->default(true),
                        Toggle::make('is_active')
                            ->label('مفعّل')
                            ->default(true),
                    ]),

                Section::make('الأسعار حسب المقاس')
                    ->description('القوة بالقيمة المطلقة (بدون إشارة). الحد الفارغ يعني مفتوح، وصف بلا حدود يطبق على أي مقاس. يُحسب السعر من العين الأقوى.')
                    ->schema([
                        Repeater::make('prices')
                            ->hiddenLabel()
                            ->relationship()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('إضافة شريحة سعر')
                            ->columns(5)
                            ->schema([
                                self::power('sph_min', 'SPH من', 20),
                                self::power('sph_max', 'SPH إلى', 20)->gte('sph_min'),
                                self::power('cyl_min', 'CYL من', 10),
                                self::power('cyl_max', 'CYL إلى', 10)->gte('cyl_min'),
                                MoneyField::make('price', 'السعر')->required(),
                            ]),
                    ]),
            ]);
    }

    private static function power(string $name, string $label, int $max): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->maxValue($max)
            ->step(0.25);
    }
}

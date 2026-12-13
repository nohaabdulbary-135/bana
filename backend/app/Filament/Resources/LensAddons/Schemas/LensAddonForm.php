<?php

namespace App\Filament\Resources\LensAddons\Schemas;

use App\Filament\Support\MoneyField;
use App\Filament\Support\SlugField;
use App\Models\LensAddon;
use App\Models\LensType;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class LensAddonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الإضافة')
                    ->columns(2)
                    ->schema([
                        SlugField::source('name')->label('الاسم')->required()->maxLength(255),
                        SlugField::slug(),
                        Select::make('group')
                            ->label('المجموعة')
                            ->helperText('الطبقات يختار العميل منها أكثر من وحدة، والباقي واحدة فقط.')
                            ->options(LensAddon::GROUPS)
                            ->in(array_keys(LensAddon::GROUPS))
                            ->required()
                            ->live(),
                        MoneyField::make('price', 'السعر')->required()->default(0),
                        TextInput::make('sort_order')
                            ->label('الترتيب')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('مفعّلة')
                            ->default(true)
                            ->inline(false),
                        Textarea::make('description')
                            ->label('الوصف للعميل')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('السعر حسب نوع العدسة')
                    ->description('أضف سطرًا لكل نوع يختلف سعره. النوع غير المذكور يأخذ «السعر» أعلاه.')
                    ->visible(fn (Get $get): bool => $get('group') === LensAddon::PER_TYPE_GROUP)
                    ->schema([
                        Repeater::make('typePrices')
                            ->hiddenLabel()
                            ->relationship()
                            ->defaultItems(0)
                            ->addActionLabel('إضافة سعر لنوع')
                            ->columns(2)
                            ->schema([
                                Select::make('lens_type_id')
                                    ->label('نوع العدسة')
                                    ->options(fn (): array => LensType::query()->orderBy('sort_order')->pluck('name', 'id')->all())
                                    ->required()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                MoneyField::make('price', 'السعر')->required(),
                            ]),
                    ]),
            ]);
    }
}

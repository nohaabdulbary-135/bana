<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\SlugField;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    /**
     * Frame shapes; keys are stored and later drive face-shape matching (SRS AI assistant).
     *
     * @var array<string, string>
     */
    public const SHAPES = [
        'rectangle' => 'مستطيل',
        'square' => 'مربع',
        'round' => 'دائري',
        'oval' => 'بيضاوي',
        'cat-eye' => 'عين القطة',
        'browline' => 'براولاين',
        'aviator' => 'طيار',
        'geometric' => 'هندسي',
    ];

    /**
     * @var array<string, string>
     */
    public const MATERIALS = [
        'acetate' => 'أسيتات',
        'metal' => 'معدن',
        'acetate & metal' => 'أسيتات ومعدن',
        'titanium' => 'تيتانيوم',
        'tr90' => 'TR90',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الإطار')
                    ->columns(2)
                    ->schema([
                        SlugField::source('name')->label('الاسم')->required()->maxLength(255),
                        SlugField::slug(),
                        Select::make('brand_id')
                            ->label('الماركة')
                            ->relationship('brand', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('categories')
                            ->label('الفئات')
                            ->relationship('categories', 'name')
                            ->multiple()
                            ->preload(),
                        Select::make('shape')
                            ->label('الشكل')
                            ->options(self::SHAPES),
                        Select::make('material')
                            ->label('الخامة')
                            ->options(self::MATERIALS),
                        Textarea::make('description')
                            ->label('الوصف')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('المقاسات (ملم)')
                    ->columns(3)
                    ->schema([
                        TextInput::make('lens_width')->label('عرض العدسة')->numeric()->minValue(30)->maxValue(70),
                        TextInput::make('bridge_width')->label('الجسر')->numeric()->minValue(10)->maxValue(30),
                        TextInput::make('temple_length')->label('الذراع')->numeric()->minValue(100)->maxValue(170),
                    ]),

                Section::make('الظهور')
                    ->columns(3)
                    ->schema([
                        Toggle::make('is_active')->label('مفعّل')->default(true),
                        Toggle::make('is_new')->label('جديد'),
                        Toggle::make('is_bestseller')->label('عليه طلب'),
                    ]),

                Section::make('الألوان والأسعار')
                    ->description('كل لون صنف مستقل بكود وصورة وسعر. سعر قبل الخصم يُعرض مشطوبًا مع نسبة الخصم.')
                    ->schema([
                        Repeater::make('variants')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->collapsible()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('إضافة لون')
                            ->itemLabel(fn (array $state): ?string => $state['color_name'] ?? null)
                            ->columns(3)
                            ->schema([
                                TextInput::make('color_name')->label('اسم اللون')->required()->maxLength(255),
                                ColorPicker::make('color_hex')->label('اللون')->required()->regex('/^#[0-9A-Fa-f]{6}$/'),
                                TextInput::make('sku')
                                    ->label('كود الصنف (SKU)')
                                    ->required()
                                    ->maxLength(255)
                                    ->distinct()
                                    ->unique(ignoreRecord: true),
                                self::money('price', 'السعر')->required(),
                                self::money('compare_at_price', 'السعر قبل الخصم')->gt('price'),
                                Toggle::make('is_active')->label('مفعّل')->default(true)->inline(false),
                                FileUpload::make('image_path')
                                    ->label('الصورة')
                                    ->helperText('PNG أو WebP بخلفية شفافة.')
                                    ->disk('public')
                                    ->directory('products')
                                    ->acceptedFileTypes(['image/png', 'image/webp', 'image/jpeg'])
                                    ->maxSize(4096)
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    /**
     * A price field typed in whole currency units but stored in the smallest unit (config bana.currency).
     */
    private static function money(string $name, string $label): TextInput
    {
        $factor = 10 ** config('bana.currency.decimals');

        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->suffix(config('bana.currency.code'))
            ->formatStateUsing(fn (?int $state): int|float|null => $state === null ? null : $state / $factor)
            ->dehydrateStateUsing(fn (int|float|string|null $state): ?int => blank($state) ? null : (int) round((float) $state * $factor));
    }
}

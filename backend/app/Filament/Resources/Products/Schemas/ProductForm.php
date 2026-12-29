<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\MoneyField;
use App\Filament\Support\SlugField;
use App\Models\Product;
use App\Services\LightImages;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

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
                Section::make('بيانات المنتج')
                    ->columns(2)
                    ->schema([
                        Select::make('kind')
                            ->label('نوع المنتج')
                            ->options(Product::KINDS)
                            ->default('frame')
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->columnSpanFull(),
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
                            // Frames take the frame categories; contact lenses and accessories take their own types.
                            ->relationship('categories', 'name', fn (Builder $query, Get $get): Builder => $query->whereIn(
                                'kind', $get('kind') === 'frame' ? ['audience', 'type'] : [$get('kind')],
                            ))
                            ->multiple()
                            ->preload(),
                        Select::make('shape')
                            ->label('الشكل')
                            ->options(self::SHAPES)
                            ->visible(fn (Get $get): bool => $get('kind') === 'frame'),
                        Select::make('material')
                            ->label('الخامة')
                            ->options(self::MATERIALS)
                            ->visible(fn (Get $get): bool => $get('kind') === 'frame'),
                        Select::make('wear_period')
                            ->label('مدة الاستخدام')
                            ->options(Product::WEAR_PERIODS)
                            ->required()
                            ->visible(fn (Get $get): bool => $get('kind') === 'contact'),
                        Select::make('lens_design')
                            ->label('نوع التصحيح')
                            ->options(Product::LENS_DESIGNS)
                            ->default('sphere')
                            ->required()
                            ->visible(fn (Get $get): bool => $get('kind') === 'contact'),
                        TextInput::make('pack_size')
                            ->label('عدد العدسات في العلبة')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->visible(fn (Get $get): bool => $get('kind') === 'contact'),
                        Textarea::make('description')
                            ->label('الوصف')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('المقاسات (ملم)')
                    ->visible(fn (Get $get): bool => $get('kind') === 'frame')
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

                Section::make('الأصناف والأسعار')
                    ->description('كل لون (وفي العدسات اللاصقة كل لون ومقاس) صنف مستقل بكود ومخزون وسعر. سعر قبل الخصم يُعرض مشطوبًا مع نسبة الخصم.')
                    ->schema([
                        Repeater::make('variants')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->collapsible()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('إضافة صنف')
                            ->itemLabel(fn (array $state): ?string => collect([$state['color_name'] ?? null, $state['sph'] ?? null, $state['sku'] ?? null])->filter(fn ($part): bool => filled($part))->implode(' · ') ?: null)
                            ->columns(3)
                            ->schema([
                                TextInput::make('color_name')
                                    ->label(fn (Get $get): string => $get('../../kind') === 'accessory' ? 'الخيار (الحجم مثلًا)' : 'اسم اللون')
                                    ->helperText(fn (Get $get): ?string => $get('../../kind') === 'contact' ? 'للعدسة الشفافة اكتب «شفافة».' : null)
                                    ->required()
                                    ->maxLength(255),
                                ColorPicker::make('color_hex')
                                    ->label('اللون')
                                    ->required()
                                    ->regex('/^#[0-9A-Fa-f]{6}$/')
                                    ->visible(fn (Get $get): bool => $get('../../kind') !== 'accessory'),
                                TextInput::make('sku')
                                    ->label('كود الصنف (SKU)')
                                    ->required()
                                    ->maxLength(255)
                                    ->distinct()
                                    ->unique(ignoreRecord: true),
                                self::power('sph', 'SPH', -30, 30),
                                self::power('cyl', 'CYL', -10, 10),
                                TextInput::make('axis')
                                    ->label('AXIS')
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(180)
                                    ->visible(fn (Get $get): bool => $get('../../kind') === 'contact'),
                                self::power('add_power', 'ADD', 0, 4),
                                MoneyField::make('price', 'السعر')->required(),
                                MoneyField::make('compare_at_price', 'السعر قبل الخصم')->gt('price'),
                                Toggle::make('is_active')->label('مفعّل')->default(true)->inline(false),
                                FileUpload::make('image_path')
                                    ->label('الصورة')
                                    ->helperText('PNG أو WebP بخلفية شفافة، بعرض 1200 بكسل تقريبًا. يصغّرها النظام تلقائيًا.')
                                    ->disk('public')
                                    ->directory('products')
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => LightImages::store($file, 'products'))
                                    ->acceptedFileTypes(['image/png', 'image/webp', 'image/jpeg'])
                                    ->maxSize(4096)
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    /** A contact lens power field, in quarter steps. */
    private static function power(string $name, string $label, int $min, int $max): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue($min)
            ->maxValue($max)
            ->step(0.25)
            ->visible(fn (Get $get): bool => $get('../../kind') === 'contact');
    }
}

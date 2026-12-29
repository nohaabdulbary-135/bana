<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Banners\Pages\EditBanner;
use App\Filament\Resources\Banners\Pages\ListBanners;
use App\Filament\Support\RequiresPermission;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\LightImages;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * The offers at the top of the app home, shown in turn. With no live offer the app shows a general text about bana.
 */
class BannerResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Banner::class;

    protected static string $permission = 'catalog.manage';

    protected static ?string $modelLabel = 'عرض';

    protected static ?string $pluralModelLabel = 'العروض';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|UnitEnum|null $navigationGroup = 'الكتالوج';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('نص العرض')->columns(2)->schema([
                TextInput::make('eyebrow')->label('العنوان الصغير')->helperText('مثل: عرض الشتاء.')->maxLength(60),
                TextInput::make('title')->label('نص العرض')->helperText('مثل: خصم 20% على العدسات المضادة للانعكاس.')->required()->maxLength(120),
                TextInput::make('button_label')->label('نص الزر')->helperText('مثل: تسوّق الآن. اتركه فارغًا لإخفاء الزر.')->maxLength(30),
                FileUpload::make('image_path')->label('صورة العرض')->helperText('اختيارية. PNG بخلفية شفافة تظهر أجمل.')->disk('public')->directory('banners')->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => LightImages::store($file, 'banners'))->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
            ]),
            Section::make('إلى أين يذهب العميل عند الضغط')->columns(2)->schema([
                Select::make('target_type')->label('الوجهة')->options(Banner::TARGETS)->default('sale')->required()->live(),
                Select::make('target_value')->label('اختر')->searchable()
                    ->visible(fn (Get $get): bool => in_array($get('target_type'), ['category', 'brand', 'product'], true))
                    ->required(fn (Get $get): bool => in_array($get('target_type'), ['category', 'brand', 'product'], true))
                    ->options(fn (Get $get): array => match ($get('target_type')) {
                        'category' => Category::active()->orderBy('sort_order')->pluck('name', 'slug')->all(),
                        'brand' => Brand::active()->orderBy('sort_order')->pluck('name', 'slug')->all(),
                        'product' => Product::active()->orderBy('name')->pluck('name', 'slug')->all(),
                        default => [],
                    }),
            ]),
            Section::make('الظهور')->columns(2)->schema([
                Toggle::make('is_active')->label('مفعّل')->default(true),
                TextInput::make('sort_order')->label('الترتيب')->helperText('كل العروض الفعّالة تظهر بالتناوب. الأصغر رقمًا يظهر أولًا، ويمكنك ترتيبها بالسحب من الجدول.')->numeric()->minValue(0)->default(0)->required(),
                DateTimePicker::make('starts_at')->label('يبدأ في')->helperText('اختياري.'),
                DateTimePicker::make('ends_at')->label('ينتهي في')->helperText('اختياري. بعده يختفي العرض تلقائيًا.')->afterOrEqual('starts_at'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('كل عرض فعّال يظهر للعميل في الصفحة الرئيسية، وتتبدّل العروض تلقائيًا كل بضع ثوانٍ (حتى 10 عروض).')
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('image_path')->label('الصورة')->disk('public'),
                TextColumn::make('title')->label('العرض')->searchable(),
                TextColumn::make('target_type')->label('الوجهة')->formatStateUsing(fn (string $state): string => Banner::TARGETS[$state] ?? $state),
                TextColumn::make('status')->label('الحالة')->badge()->state(fn (Banner $record): string => $record->status())
                    ->color(fn (string $state): string => $state === 'يظهر الآن' ? 'success' : 'gray'),
                TextColumn::make('ends_at')->label('ينتهي')->dateTime()->placeholder('بلا نهاية'),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBanners::route('/'),
            'create' => CreateBanner::route('/create'),
            'edit' => EditBanner::route('/{record}/edit'),
        ];
    }
}

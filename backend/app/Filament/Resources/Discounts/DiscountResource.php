<?php

namespace App\Filament\Resources\Discounts;

use App\Filament\Resources\Discounts\Pages\CreateDiscount;
use App\Filament\Resources\Discounts\Pages\EditDiscount;
use App\Filament\Resources\Discounts\Pages\ListDiscounts;
use App\Filament\Support\RequiresPermission;
use App\Models\Brand;
use App\Models\Discount;
use App\Models\Product;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class DiscountResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Discount::class;

    protected static string $permission = 'discounts.manage';

    protected static ?string $modelLabel = 'تخفيض';

    protected static ?string $pluralModelLabel = 'التخفيضات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('التخفيض')->columns(2)->schema([
                TextInput::make('name')->label('الاسم')->required()->maxLength(80)->helperText('لك فقط، مثل: تخفيضات العيد.'),
                TextInput::make('percent')->label('نسبة الخصم')->required()->integer()->minValue(1)->maxValue(99)->suffix('%'),
                DatePicker::make('starts_on')->label('يبدأ في')->helperText('فارغ: من الآن.'),
                DatePicker::make('ends_on')->label('ينتهي بنهاية يوم')->afterOrEqual('starts_on')->helperText('فارغ: حتى توقفه. بعده ترجع الأسعار تلقائيًا.'),
                Toggle::make('is_active')->label('مفعّل')->default(true),
            ]),
            Section::make('على ماذا يسري')->description('اتركها كلها فارغة ليشمل كل المتجر.')->columns(2)->schema([
                CheckboxList::make('kinds')->label('الأقسام')->options(Product::KINDS),
                Select::make('brand_ids')->label('الماركات')->multiple()->options(fn () => Brand::orderBy('name')->pluck('name', 'id')),
                Select::make('product_ids')->label('منتجات معينة')->multiple()->columnSpanFull()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Product::where('name', 'like', "%{$search}%")->limit(30)->pluck('name', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values): array => Product::whereIn('id', $values)->pluck('name', 'id')->all()),
                Toggle::make('include_discounted')->label('يشمل المنتجات المخفضة أصلًا')->columnSpanFull()
                    ->helperText('مغلق: المنتج الذي له «سعر قبل الخصم» يبقى على سعره. عند تعدد التخفيضات يسري الأكبر فقط ولا تُجمع.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('percent')->label('الخصم')->suffix('%'),
                TextColumn::make('starts_on')->label('يبدأ')->date('Y-m-d')->placeholder('—'),
                TextColumn::make('ends_on')->label('ينتهي')->date('Y-m-d')->placeholder('بلا نهاية'),
                TextColumn::make('state')->label('الحالة')->badge()->state(fn (Discount $record): string => self::state($record))
                    ->color(fn (string $state): string => $state === 'سارٍ' ? 'success' : 'gray'),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    private static function state(Discount $discount): string
    {
        $today = CarbonImmutable::now(config('bana.timezone'))->toDateString();

        return match (true) {
            ! $discount->is_active => 'موقوف',
            $discount->ends_on !== null && $discount->ends_on->toDateString() < $today => 'انتهى',
            $discount->starts_on !== null && $discount->starts_on->toDateString() > $today => 'لم يبدأ',
            default => 'سارٍ',
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListDiscounts::route('/'), 'create' => CreateDiscount::route('/create'), 'edit' => EditDiscount::route('/{record}/edit')];
    }
}

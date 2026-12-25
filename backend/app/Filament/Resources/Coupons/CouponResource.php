<?php

namespace App\Filament\Resources\Coupons;

use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Filament\Support\RequiresPermission;
use App\Models\Brand;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CouponResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Coupon::class;

    protected static string $permission = 'coupons.manage';

    protected static ?string $modelLabel = 'كوبون';

    protected static ?string $pluralModelLabel = 'الكوبونات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $factor = 10 ** Currency::base()['decimals'];
        $code = Currency::base()['code'];
        // Typed in whole currency, stored in the smallest unit.
        $money = fn (string $name): TextInput => TextInput::make($name)->numeric()->minValue(0.01)->maxValue(10_000_000)->suffix($code)
            ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / $factor)
            ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round($state * $factor));

        return $schema->components([
            Section::make('الكوبون')->columns(2)->schema([
                TextInput::make('code')->label('الرمز')->required()->maxLength(40)->regex('/^\s*[A-Za-z0-9_-]+\s*$/')->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state): string => mb_strtoupper(trim($state)))
                    ->helperText('حروف إنجليزية وأرقام، مثل EID20'),
                Toggle::make('is_active')->label('مفعّل')->default(true)->inline(false),
                Select::make('type')->label('نوع الخصم')->options(Coupon::TYPES)->default('percent')->required()->live(),
                TextInput::make('value')->label('قيمة الخصم')->required()->numeric()->minValue(0.01)
                    ->maxValue(fn (Get $get): int => $get('type') === 'percent' ? 100 : 10_000_000)
                    ->rule(fn (Get $get): string => $get('type') === 'percent' ? 'integer' : 'numeric')
                    ->suffix(fn (Get $get): string => $get('type') === 'percent' ? '%' : $code)
                    ->formatStateUsing(fn (?int $state, ?Coupon $record) => $state === null || $record?->type === 'percent' ? $state : $state / $factor)
                    ->dehydrateStateUsing(fn ($state, Get $get): int => (int) round($get('type') === 'percent' ? $state : $state * $factor)),
                $money('max_discount')->label('سقف الخصم')->helperText('للنسبة المئوية. اتركه فارغًا بلا سقف.')->visible(fn (Get $get): bool => $get('type') === 'percent'),
                $money('min_order')->label('أقل قيمة للطلب')->helperText('فارغ: بلا حد.'),
            ]),
            Section::make('المدة وعدد الاستخدام')->columns(2)->schema([
                DatePicker::make('starts_on')->label('يبدأ في')->helperText('فارغ: من الآن.'),
                DatePicker::make('ends_on')->label('ينتهي بنهاية يوم')->afterOrEqual('starts_on')->helperText('فارغ: بلا نهاية.'),
                TextInput::make('usage_limit')->label('عدد المرات للجميع')->integer()->minValue(1)->helperText('فارغ: بلا حد.'),
                TextInput::make('per_customer_limit')->label('عدد المرات لكل عميل')->integer()->minValue(1)->default(1)->helperText('فارغ: بلا حد.'),
                Toggle::make('first_order_only')->label('للطلب الأول فقط'),
            ]),
            Section::make('على ماذا يسري')->columns(2)->schema([
                CheckboxList::make('kinds')->label('الأقسام')->options(Product::KINDS)->helperText('بلا اختيار: كل الأقسام.'),
                Select::make('brand_ids')->label('الماركات')->multiple()->options(fn () => Brand::orderBy('name')->pluck('name', 'id'))->helperText('بلا اختيار: كل الماركات.'),
                Toggle::make('include_discounted')->label('يشمل المنتجات المخفضة أصلًا')->default(true),
                Toggle::make('include_lenses')->label('يشمل سعر العدسات الطبية وإضافاتها')->default(true),
                Select::make('customer_ids')->label('لعملاء محددين')->multiple()->columnSpanFull()
                    ->helperText('بلا اختيار: لكل العملاء. ابحث بالاسم أو الجوال.')
                    // Names and phones only for staff who may see customers.
                    ->visible(fn (): bool => auth()->user()?->hasPermission('customers.view') ?? false)
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                        ->where(fn (Builder $q) => $q->where('phone', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                        ->limit(20)->get()->mapWithKeys(fn (Customer $c): array => [$c->id => trim($c->name.' '.$c->phone)])->all())
                    ->getOptionLabelsUsing(fn (array $values): array => Customer::whereIn('id', $values)->get()
                        ->mapWithKeys(fn (Customer $c): array => [$c->id => trim($c->name.' '.$c->phone)])->all()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $currency = Currency::base();
        $money = fn (?int $amount): string => number_format(($amount ?? 0) / 10 ** $currency['decimals'], $currency['decimals']).' '.$currency['code'];
        $used = fn (Builder $q) => $q->where('status', '!=', 'cancelled');

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['orders as uses' => $used])
                ->withSum(['orders as discounted' => $used], 'discount_amount')
                ->withSum(['orders as ordered' => $used], 'subtotal'))
            ->columns([
                TextColumn::make('code')->label('الرمز')->searchable()->copyable(),
                TextColumn::make('value')->label('الخصم')->formatStateUsing(fn (int $state, Coupon $record): string => $record->type === 'percent' ? "{$state}%" : $money($state)),
                TextColumn::make('ends_on')->label('ينتهي')->date('Y-m-d')->placeholder('بلا نهاية'),
                TextColumn::make('uses')->label('مرات الاستخدام')->formatStateUsing(fn (int $state, Coupon $record): string => $record->usage_limit ? "{$state} / {$record->usage_limit}" : (string) $state),
                TextColumn::make('discounted')->label('مجموع الخصم')->state(fn (Coupon $record): string => $money((int) $record->getAttribute('discounted'))),
                TextColumn::make('sales')->label('قيمة طلباته بعد الخصم')->state(fn (Coupon $record): string => $money((int) $record->getAttribute('ordered') - (int) $record->getAttribute('discounted'))),
                ToggleColumn::make('is_active')->label('مفعّل'),
            ])
            ->recordActions([EditAction::make()->label('تعديل')]);
    }

    /** A used coupon is part of its orders: switch it off instead. */
    public static function canDelete($record): bool
    {
        return parent::canDelete($record) && ! $record->orders()->exists();
    }

    public static function getPages(): array
    {
        return ['index' => ListCoupons::route('/'), 'create' => CreateCoupon::route('/create'), 'edit' => EditCoupon::route('/{record}/edit')];
    }
}

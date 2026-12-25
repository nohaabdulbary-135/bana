<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\RequiresPermission;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Orders for staff. Branch staff only see their own branch's orders (SRS §4 fixed rule). Prescriptions are not shown here.
 */
class OrderResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Order::class;

    protected static string $permission = 'orders.manage';

    protected static ?string $modelLabel = 'طلب';

    protected static ?string $pluralModelLabel = 'الطلبات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 1;

    /**
     * @return Builder<Order>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->when(auth()->user()?->restrictedBranchId(), fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId));
    }

    /** Orders still waiting for confirmation, shown beside «الطلبات» in the sidebar. */
    public static function getNavigationBadge(): ?string
    {
        $pending = static::getEloquentQuery()->where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'طلبات بانتظار التأكيد';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'branch']))
            ->columns([
                TextColumn::make('number')->label('رقم الطلب')->searchable()->copyable(),
                TextColumn::make('customer.name')->label('العميل')->placeholder('-')->searchable(),
                TextColumn::make('customer.phone')->label('الجوال')->searchable(),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn (string $state): string => Order::STATUSES[$state] ?? $state),
                TextColumn::make('fulfillment')->label('الاستلام')->formatStateUsing(fn (string $state): string => Order::FULFILLMENTS[$state] ?? $state),
                TextColumn::make('branch.name')->label('الفرع'),
                TextColumn::make('subtotal')->label('الإجمالي')->formatStateUsing(fn (Order $record): string => number_format($record->total() / 10 ** $record->currency_decimals, $record->currency_decimals).' '.$record->currency_code),
                TextColumn::make('created_at')->label('وقت الطلب')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('الحالة')->options(Order::STATUSES),
            ])
            ->recordActions([ViewAction::make()->label('عرض')]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}

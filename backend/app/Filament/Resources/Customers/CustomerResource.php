<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\Tables\CustomersTable;
use App\Filament\Support\RequiresPermission;
use App\Models\Customer;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Read-only list of app customers: they sign up themselves, staff never create or edit them here.
 */
class CustomerResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Customer::class;

    protected static string $permission = 'customers.view';

    protected static ?string $modelLabel = 'عميل';

    protected static ?string $pluralModelLabel = 'العملاء';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'العملاء';

    protected static ?int $navigationSort = 1;

    /**
     * Accounts their owners deleted stay only as an anonymous link for old orders; they are not listed.
     *
     * @return Builder<Customer>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('deleted_at');
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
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
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}

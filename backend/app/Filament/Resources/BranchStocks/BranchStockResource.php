<?php

namespace App\Filament\Resources\BranchStocks;

use App\Filament\Resources\BranchStocks\Pages\CreateBranchStock;
use App\Filament\Resources\BranchStocks\Pages\EditBranchStock;
use App\Filament\Resources\BranchStocks\Pages\ListBranchStocks;
use App\Filament\Resources\BranchStocks\Schemas\BranchStockForm;
use App\Filament\Resources\BranchStocks\Tables\BranchStocksTable;
use App\Models\BranchStock;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class BranchStockResource extends Resource
{
    protected static ?string $model = BranchStock::class;

    protected static ?string $modelLabel = 'كمية';

    protected static ?string $pluralModelLabel = 'المخزون';

    protected static ?string $navigationLabel = 'المخزون';

    protected static string|UnitEnum|null $navigationGroup = 'الكتالوج';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return BranchStockForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchStocksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchStocks::route('/'),
            'create' => CreateBranchStock::route('/create'),
            'edit' => EditBranchStock::route('/{record}/edit'),
        ];
    }
}

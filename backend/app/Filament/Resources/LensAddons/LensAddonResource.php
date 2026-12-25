<?php

namespace App\Filament\Resources\LensAddons;

use App\Filament\Resources\LensAddons\Pages\CreateLensAddon;
use App\Filament\Resources\LensAddons\Pages\EditLensAddon;
use App\Filament\Resources\LensAddons\Pages\ListLensAddons;
use App\Filament\Resources\LensAddons\Schemas\LensAddonForm;
use App\Filament\Resources\LensAddons\Tables\LensAddonsTable;
use App\Filament\Support\RequiresPermission;
use App\Models\LensAddon;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class LensAddonResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = LensAddon::class;

    protected static string $permission = 'catalog.manage';

    protected static ?string $modelLabel = 'خيار إضافي للعدسة';

    protected static ?string $pluralModelLabel = 'خيارات إضافية للعدسة';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'العدسات';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return LensAddonForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LensAddonsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLensAddons::route('/'),
            'create' => CreateLensAddon::route('/create'),
            'edit' => EditLensAddon::route('/{record}/edit'),
        ];
    }
}

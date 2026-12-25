<?php

namespace App\Filament\Resources\LensTypes;

use App\Filament\Resources\LensTypes\Pages\CreateLensType;
use App\Filament\Resources\LensTypes\Pages\EditLensType;
use App\Filament\Resources\LensTypes\Pages\ListLensTypes;
use App\Filament\Resources\LensTypes\Schemas\LensTypeForm;
use App\Filament\Resources\LensTypes\Tables\LensTypesTable;
use App\Filament\Support\RequiresPermission;
use App\Models\LensType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

class LensTypeResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = LensType::class;

    protected static string $permission = 'catalog.manage';

    protected static ?string $modelLabel = 'نوع عدسة';

    protected static ?string $pluralModelLabel = 'أنواع العدسات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static string|UnitEnum|null $navigationGroup = 'العدسات';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return LensTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LensTypesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLensTypes::route('/'),
            'create' => CreateLensType::route('/create'),
            'edit' => EditLensType::route('/{record}/edit'),
        ];
    }
}

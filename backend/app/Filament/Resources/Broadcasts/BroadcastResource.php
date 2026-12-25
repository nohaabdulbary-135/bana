<?php

namespace App\Filament\Resources\Broadcasts;

use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Filament\Support\RequiresPermission;
use App\Models\Broadcast;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BroadcastResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Broadcast::class;

    protected static string $permission = 'broadcasts.send';

    protected static ?string $modelLabel = 'إشعار عرض';

    protected static ?string $pluralModelLabel = 'إشعارات العروض';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('العنوان')->searchable(),
                TextColumn::make('body')->label('النص')->wrap(),
                TextColumn::make('recipients')->label('وصل صندوق')->suffix(' عميل'),
                TextColumn::make('devices')->label('أُرسل إلى')->suffix(' جوال'),
                TextColumn::make('user.name')->label('أرسله'),
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i', config('bana.timezone')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBroadcasts::route('/')];
    }
}

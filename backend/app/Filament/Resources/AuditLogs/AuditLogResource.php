<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Support\RequiresPermission;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Read-only: who opened medical data and when. Nobody can edit or delete entries from the panel.
 */
class AuditLogResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = AuditLog::class;

    protected static string $permission = 'audit.view';

    protected static ?string $modelLabel = 'سجل';

    protected static ?string $pluralModelLabel = 'سجل التدقيق';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'الإعدادات';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('الوقت')->dateTime()->sortable(),
                TextColumn::make('user.name')->label('الموظف')->placeholder('-')->searchable(),
                TextColumn::make('action')->label('العملية')->formatStateUsing(fn (string $state): string => AuditLog::ACTIONS[$state] ?? $state),
                TextColumn::make('subject_id')->label('رقم السجل'),
                TextColumn::make('ip')->label('العنوان'),
            ])
            ->filters([SelectFilter::make('action')->label('العملية')->options(AuditLog::ACTIONS)]);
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
        return ['index' => ListAuditLogs::route('/')];
    }
}

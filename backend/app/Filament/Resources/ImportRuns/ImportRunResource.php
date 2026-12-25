<?php

namespace App\Filament\Resources\ImportRuns;

use App\Filament\Resources\ImportRuns\Pages\ListImportRuns;
use App\Filament\Support\RequiresPermission;
use App\Models\ImportRun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Read-only history of Excel imports, with the rejected rows of each run.
 */
class ImportRunResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = ImportRun::class;

    protected static string $permission = 'imports.manage';

    protected static ?string $modelLabel = 'عملية استيراد';

    protected static ?string $pluralModelLabel = 'سجل الاستيراد';

    protected static ?string $navigationLabel = 'سجل الاستيراد';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = 'الكتالوج';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('التاريخ')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('user.name')->label('المستخدم')->placeholder('—'),
                TextColumn::make('type')->label('النوع')->formatStateUsing(fn (string $state): string => ImportRun::TYPES[$state] ?? $state)->badge(),
                TextColumn::make('filename')->label('الملف')->limit(30),
                TextColumn::make('created_count')->label('جديد'),
                TextColumn::make('updated_count')->label('محدّث'),
                TextColumn::make('unchanged_count')->label('بدون تغيير'),
                TextColumn::make('failed_count')->label('مرفوض')->color(fn (int $state): ?string => $state > 0 ? 'danger' : null),
            ])
            ->recordActions([
                Action::make('failures')
                    ->label('الصفوف المرفوضة')
                    ->visible(fn (ImportRun $record): bool => $record->failed_count > 0)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->modalContent(fn (ImportRun $record): HtmlString => new HtmlString(
                        '<ul>'.collect($record->failures)->map(fn (array $failure): string => '<li>صف '.$failure['row'].': '.e($failure['reason']).'</li>')->implode('').'</ul>'
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImportRuns::route('/'),
        ];
    }
}

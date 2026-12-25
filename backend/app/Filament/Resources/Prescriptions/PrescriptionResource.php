<?php

namespace App\Filament\Resources\Prescriptions;

use App\Filament\Resources\Prescriptions\Pages\ListPrescriptions;
use App\Filament\Resources\Prescriptions\Pages\ViewPrescription;
use App\Models\Prescription;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Prescriptions for review. A doctor sees only what is assigned to them; technicians see everything (SRS §4).
 * The list never shows medical values; opening one is written to the audit log.
 */
class PrescriptionResource extends Resource
{
    protected static ?string $model = Prescription::class;

    protected static ?string $modelLabel = 'وصفة';

    protected static ?string $pluralModelLabel = 'الوصفات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasPermission('prescriptions.review') || $user->hasPermission('prescriptions.review_all'));
    }

    /**
     * @return Builder<Prescription>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->when(! $user?->hasPermission('prescriptions.review_all'), fn (Builder $query) => $query->where('assigned_to', $user?->id));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'assignee']))
            ->columns([
                TextColumn::make('id')->label('#'),
                TextColumn::make('label')->label('التسمية')->placeholder('-'),
                TextColumn::make('customer.name')->label('العميل')->placeholder('-')->searchable(),
                TextColumn::make('status')->label('الحالة')->badge()->formatStateUsing(fn (string $state): string => Prescription::STATUSES[$state] ?? $state),
                TextColumn::make('assignee.name')->label('المسندة إلى')->placeholder('غير مسندة'),
                TextColumn::make('created_at')->label('وصلت')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label('الحالة')->options(Prescription::STATUSES)])
            ->recordActions([ViewAction::make()->label('فتح')]);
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
            'index' => ListPrescriptions::route('/'),
            'view' => ViewPrescription::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\Resources\PaymentMethods;

use App\Filament\Resources\PaymentMethods\Pages\EditPaymentMethod;
use App\Filament\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Filament\Support\RequiresPermission;
use App\Models\PaymentMethod;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Switch payment methods on or off and set the deposit share. Online gateways join this list as adapters (SRS §6).
 */
class PaymentMethodResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = PaymentMethod::class;

    protected static string $permission = 'settings.manage';

    protected static ?string $modelLabel = 'طريقة دفع';

    protected static ?string $pluralModelLabel = 'طرق الدفع';

    protected static string|UnitEnum|null $navigationGroup = 'الإعدادات';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('طريقة الدفع')->columns(2)->schema([
                TextInput::make('name')->label('الاسم الظاهر للعميل')->required()->maxLength(255),
                TextInput::make('deposit_percent')->label('نسبة العربون %')->helperText('0 = يُدفع كامل المبلغ عند الاستلام.')->numeric()->minValue(0)->maxValue(100)->required(),
                TextInput::make('sort_order')->label('الترتيب')->numeric()->minValue(0)->required(),
                Toggle::make('is_active')->label('مفعّلة'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('الطريقة'),
                TextColumn::make('fulfillment')->label('تناسب')->formatStateUsing(fn (?string $state): string => match ($state) {
                    'delivery' => 'التوصيل',
                    'pickup' => 'الاستلام من الفرع',
                    default => 'الاثنين',
                }),
                TextColumn::make('deposit_percent')->label('العربون')->suffix('%'),
                ToggleColumn::make('is_active')->label('مفعّلة'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function canCreate(): bool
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
            'index' => ListPaymentMethods::route('/'),
            'edit' => EditPaymentMethod::route('/{record}/edit'),
        ];
    }
}

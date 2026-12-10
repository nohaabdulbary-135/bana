<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Business values that are one number for the whole company. Today: the safety stock (SRS §5).
 */
class GeneralSettings extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'الإعدادات';

    protected static ?string $navigationLabel = 'إعدادات عامة';

    protected static ?string $title = 'إعدادات عامة';

    protected static ?string $slug = 'general-settings';

    protected static ?int $navigationSort = 1;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['safety_stock' => Setting::safetyStock()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('المخزون')
                    ->description('المخزون في التطبيق أقدم من الحقيقي بين كل استيراد والذي يليه، فيحمي هذا الحد من بيع قطعة نفدت فعلًا.')
                    ->schema([
                        TextInput::make('safety_stock')
                            ->label('حد الأمان (قطعة)')
                            ->helperText('عدد القطع التي لا يبيعها التطبيق من كل لون في كل فرع. مثال: 1 يعني أن آخر قطعة في الفرع لا تُعرض للبيع. 0 يعطّل الحد.')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('حفظ')->submit('save')]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        Setting::put(Setting::SAFETY_STOCK, (int) $data['safety_stock']);

        Notification::make()->title('تم الحفظ')->success()->send();
    }
}

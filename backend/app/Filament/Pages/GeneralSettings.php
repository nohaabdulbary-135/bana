<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Business values that hold for the whole company: the safety stock (SRS §5) and order alerts.
 */
class GeneralSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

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
        $this->form->fill([
            'safety_stock' => Setting::safetyStock(),
            'low_stock' => Setting::lowStock(),
            'email_alerts' => Setting::emailAlerts(),
            'whatsapp_alerts' => Setting::whatsAppAlerts(),
            'pending_hours' => Setting::pendingReminderHours(),
        ]);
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
                        TextInput::make('low_stock')
                            ->label('حد «قارب على النفاد» (قطعة)')
                            ->helperText('يظهر في التقارير كل لون متاحه للبيع في الفرع هذا العدد أو أقل.')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->required(),
                    ]),
                Section::make('تنبيهات الطلبات')
                    ->description('تنبيه الجرس في اللوحة يعمل دائمًا. هنا تختار ما يُرسل معه لموظفي الطلبات عند طلب جديد وعند تأخر تأكيد طلب.')
                    ->schema([
                        Toggle::make('email_alerts')
                            ->label('إرسال بالبريد الإلكتروني')
                            ->helperText('يصل على بريد حساب الموظف. يحتاج ضبط خادم البريد على السيرفر.'),
                        Toggle::make('whatsapp_alerts')
                            ->label('إرسال بالواتساب')
                            ->helperText('يصل على رقم واتساب الموظف (صفحة المستخدمين). يحتاج حساب WhatsApp Business للشركة وقوالب معتمدة.'),
                        TextInput::make('pending_hours')
                            ->label('التذكير بالطلب المعلّق بعد (ساعات)')
                            ->helperText('إذا بقي الطلب «بانتظار التأكيد» هذه المدة يُرسل تذكير، ويتكرر كل نفس المدة. 0 يوقف التذكير.')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(168)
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
        Setting::put(Setting::LOW_STOCK, (int) $data['low_stock']);
        Setting::put(Setting::EMAIL_ALERTS, (bool) $data['email_alerts']);
        Setting::put(Setting::WHATSAPP_ALERTS, (bool) $data['whatsapp_alerts']);
        Setting::put(Setting::PENDING_REMINDER_HOURS, (int) $data['pending_hours']);

        Notification::make()->title('تم الحفظ')->success()->send();
    }
}

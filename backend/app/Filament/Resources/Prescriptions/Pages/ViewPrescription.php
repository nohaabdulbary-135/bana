<?php

namespace App\Filament\Resources\Prescriptions\Pages;

use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Models\AuditLog;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PrescriptionReviewedNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewPrescription extends ViewRecord
{
    protected static string $resource = PrescriptionResource::class;

    /**
     * Opening the page is itself an access to medical data, so it is logged (once per page load).
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless(auth()->user()->canReviewPrescription($this->getRecord()), 403);

        AuditLog::record('prescription.viewed', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')
                ->label('إسناد')
                ->visible(fn (): bool => auth()->user()->hasPermission('prescriptions.review_all'))
                ->schema([
                    Select::make('user_id')->label('المراجِع')->required()->options(fn (): array => User::query()->with('role')->get()
                        ->filter(fn (User $user): bool => $user->is_active && ($user->hasPermission('prescriptions.review') || $user->hasPermission('prescriptions.review_all')))
                        ->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data): void {
                    $this->getRecord()->update(['assigned_to' => $data['user_id']]);
                    AuditLog::record('prescription.assigned', $this->getRecord(), meta: ['assigned_to' => (int) $data['user_id']]);
                    Notification::make()->title('تم الإسناد.')->success()->send();
                }),
            Action::make('approve')
                ->label('اعتماد')
                ->color('success')
                ->visible(fn (): bool => $this->getRecord()->status === 'pending')
                ->schema([Textarea::make('notes')->label('ملاحظات (اختياري)')->maxLength(1000)])
                ->action(fn (array $data) => $this->decide('approved', $data['notes'] ?? null)),
            Action::make('reject')
                ->label('رفض')
                ->color('danger')
                ->visible(fn (): bool => $this->getRecord()->status === 'pending')
                ->schema([Textarea::make('notes')->label('سبب الرفض (يراه العميل)')->required()->maxLength(1000)])
                ->action(fn (array $data) => $this->decide('rejected', $data['notes'])),
        ];
    }

    private function decide(string $decision, ?string $notes): void
    {
        $prescription = $this->getRecord();
        abort_unless(auth()->user()->canReviewPrescription($prescription) && $prescription->status === 'pending', 403);

        $prescription->reviews()->create(['user_id' => auth()->id(), 'decision' => $decision, 'notes' => $notes]);
        $prescription->update(['status' => $decision]);
        AuditLog::record($decision === 'approved' ? 'prescription.approved' : 'prescription.rejected', $prescription);

        $prescription->customer->notify(new PrescriptionReviewedNotification($prescription));

        Notification::make()->title($decision === 'approved' ? 'تم اعتماد الوصفة.' : 'تم رفض الوصفة.')->success()->send();
        $this->refreshFormData(['status']);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('الوصفة')->columns(3)->schema([
                TextEntry::make('label')->label('التسمية')->placeholder('-'),
                TextEntry::make('status')->label('الحالة')->badge()->formatStateUsing(fn (string $state): string => Prescription::STATUSES[$state] ?? $state),
                TextEntry::make('assignee.name')->label('المسندة إلى')->placeholder('غير مسندة'),
                TextEntry::make('customer.name')->label('العميل')->placeholder('-'),
                TextEntry::make('created_at')->label('وصلت')->dateTime(),
                TextEntry::make('consented_at')->label('موافقة العميل على الحفظ')->dateTime()->placeholder('قبل طلب الموافقة'),
                TextEntry::make('image_path')->label('صورة الوصفة')->placeholder('لا توجد صورة')
                    ->formatStateUsing(fn (): string => 'فتح الصورة')
                    ->url(fn (Prescription $record): ?string => $record->image_path ? route('prescriptions.image', $record) : null, shouldOpenInNewTab: true),
            ]),
            Section::make('القيم')->columns(5)->schema([
                TextEntry::make('right_eye')->label('العين اليمنى')->state(fn (Prescription $record): string => self::eye($record->values['right'] ?? null))->columnSpan(2),
                TextEntry::make('left_eye')->label('العين اليسرى')->state(fn (Prescription $record): string => self::eye($record->values['left'] ?? null))->columnSpan(2),
                TextEntry::make('pd')->label('PD')->state(fn (Prescription $record): string => (string) ($record->values['pd'] ?? '-')),
            ]),
            Section::make('سجل المراجعة')->schema([
                RepeatableEntry::make('reviews')->hiddenLabel()->placeholder('لا مراجعات بعد')->columns(4)->schema([
                    TextEntry::make('reviewer.name')->label('المراجِع')->placeholder('-'),
                    TextEntry::make('decision')->label('القرار')->formatStateUsing(fn (string $state): string => $state === 'approved' ? 'اعتماد' : 'رفض'),
                    TextEntry::make('notes')->label('الملاحظات')->placeholder('-'),
                    TextEntry::make('created_at')->label('الوقت')->dateTime(),
                ]),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $eye
     */
    public static function eye(?array $eye): string
    {
        if (! is_array($eye)) {
            return 'لم تُدخل القيم (انظر الصورة)';
        }

        return collect(['sph' => 'SPH', 'cyl' => 'CYL', 'axis' => 'AXIS', 'add' => 'ADD'])
            ->filter(fn (string $label, string $key): bool => ($eye[$key] ?? null) !== null)
            ->map(fn (string $label, string $key): string => "{$label} {$eye[$key]}")
            ->implode(' / ');
    }
}

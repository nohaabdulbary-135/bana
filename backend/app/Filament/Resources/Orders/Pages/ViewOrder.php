<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Prescriptions\Pages\ViewPrescription;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use App\Services\OrderPlacer;
use App\Services\PaymentRecorder;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    /**
     * Prescription values typed or picked at checkout are shown only to reviewers, and each page load that shows them is audited.
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $revealed = $this->getRecord()->items->filter(fn (OrderItem $item): bool => self::canSeePrescription($item))->pluck('id');

        if ($revealed->isNotEmpty()) {
            AuditLog::record('order.prescription_viewed', $this->getRecord(), meta: ['order_item_ids' => $revealed->values()->all()]);
        }
    }

    /**
     * A saved prescription follows its own review rule (assigned or review-all); values typed at checkout have no
     * assignee, so only review-all may see them.
     */
    public static function canSeePrescription(OrderItem $item): bool
    {
        /** @var User $user */
        $user = auth()->user();

        if ($item->prescription === null) {
            return false;
        }

        return $item->prescriptionRecord !== null
            ? $user->canReviewPrescription($item->prescriptionRecord)
            : $user->hasPermission('prescriptions.review_all');
    }

    /**
     * One button per status the order can move to next.
     */
    protected function getHeaderActions(): array
    {
        $steps = [
            'confirmed' => ['تأكيد التوفر', 'success'],
            'preparing' => ['بدء التجهيز', 'info'],
            'ready' => ['جاهز', 'info'],
            'completed' => ['تم التسليم', 'success'],
            'cancelled' => ['إلغاء الطلب', 'danger'],
        ];

        return collect($steps)->map(fn (array $step, string $status): Action => Action::make("to_{$status}")
            ->label($step[0])
            ->color($step[1])
            ->visible(fn (): bool => $this->getRecord()->canMoveTo($status))
            ->requiresConfirmation()
            ->modalDescription(fn (): ?string => $this->moneyWarning($status))
            ->schema(fn (): array => $status === 'completed' && $this->getRecord()->remainingAmount() > 0 ? [
                Select::make('received')->label('كيف استلمت المبلغ المتبقي؟')
                    ->options([...Payment::MANUAL_METHODS, 'none' => 'لم يُستلم بعد'])->required(),
            ] : [])
            ->action(function (array $data) use ($status): void {
                $this->moveOrder($this->getRecord(), $status, $data['received'] ?? 'none');
                $this->refreshFormData(['status']);
            }))
            ->push($this->paymentAction('record_payment', 'تسجيل دفعة', refund: false))
            ->push($this->paymentAction('record_refund', 'تسجيل استرجاع', refund: true))
            ->values()->all();
    }

    private function moneyWarning(string $status): ?string
    {
        /** @var Order $order */
        $order = $this->getRecord();

        return match (true) {
            in_array($status, ['confirmed', 'preparing', 'ready'], true) && $order->paidAmount() === 0
                && PaymentMethod::where('key', $order->payment_method)->whereNotNull('provider')->exists() => 'اختار العميل الدفع الإلكتروني ولم يدفع بعد. تأكد منه قبل المتابعة.',
            $status === 'completed' && $order->remainingAmount() > 0 => 'المتبقي على العميل: '.self::money($order->remainingAmount(), $order),
            $status === 'cancelled' && $order->paidAmount() > 0 => 'دفع العميل '.self::money($order->paidAmount(), $order).'. أعد المبلغ إليه ثم سجّل الاسترجاع.',
            default => null,
        };
    }

    /**
     * Records money that staff already received or gave back by hand; it moves no money itself.
     */
    private function paymentAction(string $name, string $label, bool $refund): Action
    {
        $limit = fn (): int => $refund ? $this->getRecord()->paidAmount() : $this->getRecord()->remainingAmount();
        $unit = fn (): int => 10 ** $this->getRecord()->currency_decimals;

        return Action::make($name)
            ->label($label)
            ->modalSubmitActionLabel('تسجيل')
            ->color('gray')
            ->visible(fn (): bool => $limit() > 0)
            ->modalDescription(fn (): string => ($refund ? 'المدفوع: ' : 'المتبقي: ').self::money($limit(), $this->getRecord()))
            ->schema([
                TextInput::make('amount')->label('المبلغ')->numeric()->required()
                    ->default(fn (): float => $limit() / $unit())
                    ->minValue(fn (): float => 1 / $unit())
                    ->maxValue(fn (): float => $limit() / $unit())
                    ->step(fn (): float => 1 / $unit())
                    ->suffix(fn (): string => $this->getRecord()->currency_code),
                Select::make('method')->label('الطريقة')->options($refund ? Payment::REFUND_METHODS : Payment::MANUAL_METHODS)->required(),
                TextInput::make('note')->label('ملاحظة')->placeholder('رقم الإيصال أو التحويل')->maxLength(200),
            ])
            ->action(function (array $data) use ($refund, $unit): void {
                $order = $this->getRecord();
                $amount = (int) round((float) $data['amount'] * $unit());
                $recorder = app(PaymentRecorder::class);

                try {
                    $refund
                        ? $recorder->refund($order, $amount, $data['method'], auth()->user(), $data['note'] ?? null)
                        : $recorder->receive($order, $amount, $data['method'], auth()->user(), $data['note'] ?? null);
                    Notification::make()->title($refund ? 'سُجّل الاسترجاع.' : 'سُجّلت الدفعة.')->success()->send();
                } catch (ValidationException $e) {
                    // Someone else recorded a payment while this window was open.
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
                $order->refresh();
            });
    }

    private function moveOrder(Order $order, string $status, string $received = 'none'): void
    {
        $moved = DB::transaction(function () use ($order, $status, $received): ?Order {
            $moved = app(OrderPlacer::class)->transition($order, $status);

            if ($moved !== null && $status === 'completed' && $received !== 'none' && $moved->remainingAmount() > 0) {
                app(PaymentRecorder::class)->receive($moved, $moved->remainingAmount(), $received, auth()->user());
            }

            return $moved;
        });
        $order->refresh();

        if ($moved === null) {
            Notification::make()->title('لا يمكن نقل الطلب إلى هذه الحالة.')->danger()->send();

            return;
        }

        $moved->customer->notify(new OrderStatusNotification($moved));

        Notification::make()->title('تم تحديث حالة الطلب.')->success()->send();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('الطلب')->columns(3)->schema([
                TextEntry::make('number')->label('رقم الطلب'),
                TextEntry::make('status')->label('الحالة')->badge()->formatStateUsing(fn (string $state): string => Order::STATUSES[$state] ?? $state),
                TextEntry::make('created_at')->label('وقت الطلب')->dateTime(),
                TextEntry::make('customer.name')->label('العميل')->placeholder('-'),
                TextEntry::make('customer.phone')->label('الجوال'),
                TextEntry::make('branch.name')->label('الفرع'),
                TextEntry::make('fulfillment')->label('الاستلام')->formatStateUsing(fn (string $state): string => Order::FULFILLMENTS[$state] ?? $state),
                TextEntry::make('address')->label('عنوان التوصيل')->placeholder('-')->formatStateUsing(fn ($state): string => collect($state)->only(['city', 'district', 'street', 'notes'])->filter()->implode('، '))->columnSpan(2),
                TextEntry::make('notes')->label('ملاحظات العميل')->placeholder('-')->columnSpanFull(),
            ]),
            Section::make('الدفع')->columns(3)->schema([
                TextEntry::make('payment_method')->label('الطريقة')->formatStateUsing(fn (string $state): string => PaymentMethod::where('key', $state)->value('name') ?? $state),
                TextEntry::make('coupon_code')->label('الكوبون')->visible(fn (Order $record): bool => filled($record->coupon_code)),
                TextEntry::make('discount_amount')->label('الخصم')->visible(fn (Order $record): bool => $record->discount_amount > 0)
                    ->formatStateUsing(fn (int $state, Order $record): string => self::money($state, $record)),
                TextEntry::make('delivery_fee')->label('رسوم التوصيل')->visible(fn (Order $record): bool => $record->fulfillment === 'delivery')
                    ->formatStateUsing(fn (int $state, Order $record): string => $state > 0 ? self::money($state, $record) : 'مجاني'),
                TextEntry::make('subtotal')->label('الإجمالي')->formatStateUsing(fn (Order $record): string => self::money($record->total(), $record)),
                TextEntry::make('deposit_amount')->label('العربون')->formatStateUsing(fn (int $state, Order $record): string => self::money($state, $record)),
                TextEntry::make('paid')->label('المدفوع')->state(fn (Order $record): string => self::money($record->paidAmount(), $record)),
                TextEntry::make('remaining')->label('المتبقي')->state(fn (Order $record): string => self::money($record->remainingAmount(), $record)),
                TextEntry::make('is_estimated')->label('السعر')->formatStateUsing(fn (bool $state): string => $state ? 'تقديري: يؤكد الفني سعر العدسة' : 'نهائي')->columnSpanFull(),
            ]),
            Section::make('سجل المدفوعات')->columnSpanFull()->visible(fn (Order $record): bool => $record->payments->isNotEmpty())->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->columns(5)->schema([
                    TextEntry::make('type')->label('النوع')->badge()
                        ->color(fn (string $state, Payment $record): string => $record->status !== 'paid' ? 'gray' : ($state === 'refund' ? 'danger' : 'success'))
                        ->formatStateUsing(fn (string $state, Payment $record): string => (Payment::TYPES[$state] ?? $state).($record->status !== 'paid' ? ' ('.Payment::STATUSES[$record->status].')' : '')),
                    TextEntry::make('amount')->label('المبلغ')->formatStateUsing(fn (int $state, Payment $record): string => self::money($state, $record->order)),
                    TextEntry::make('method')->label('الطريقة')->formatStateUsing(fn (string $state, Payment $record): string => $record->methodLabel()),
                    TextEntry::make('user.name')->label('سجّلها')->placeholder('العميل'),
                    TextEntry::make('paid_at')->label('الوقت')->placeholder('-')->dateTime(),
                    TextEntry::make('note')->label('ملاحظة')->columnSpanFull()->visible(fn (Payment $record): bool => filled($record->note)),
                ]),
            ]),
            Section::make('القطع')->columnSpanFull()->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product_name')->label('المنتج')->formatStateUsing(fn ($state, $record): string => "{$state} - {$record->color_name} ({$record->sku})"),
                    TextEntry::make('quantity')->label('الكمية'),
                    TextEntry::make('lens_name')->label('العدسة')->placeholder('بدون')->formatStateUsing(fn ($state, $record): string => $state.($record->addons ? ' + '.collect($record->addons)->pluck('name')->implode('، ') : '')),
                    TextEntry::make('rx_mode')->label('الوصفة')->helperText(fn ($record): ?string => $record->prescriptionRecord ? 'حالتها: '.Prescription::STATUSES[$record->prescriptionRecord->status] : null)->formatStateUsing(fn (string $state, OrderItem $record): string => match ($state) {
                        'manual' => 'أدخلها العميل (يراجعها الفني)',
                        // The power is chosen by the customer and never compared with the prescription, which may be for glasses.
                        'saved' => $record->variant?->product?->kind === 'contact'
                            ? 'وصفة محفوظة. قارن قوة العدسة بالوصفة قبل التجهيز'
                            : 'وصفة محفوظة',
                        'later' => 'ستُرسل لاحقًا',
                        default => 'لا يوجد',
                    }),
                    TextEntry::make('rx_values')->label('قيم الوصفة')->columnSpanFull()
                        ->visible(fn (OrderItem $record): bool => self::canSeePrescription($record))
                        ->state(fn (OrderItem $record): string => 'اليمنى: '.ViewPrescription::eye($record->prescription['right'] ?? null)
                            .' | اليسرى: '.ViewPrescription::eye($record->prescription['left'] ?? null)
                            .' | PD: '.($record->prescription['pd'] ?? '-')),
                ]),
            ]),
        ]);
    }

    private static function money(int $amount, Order $order): string
    {
        return $order->money($amount);
    }
}

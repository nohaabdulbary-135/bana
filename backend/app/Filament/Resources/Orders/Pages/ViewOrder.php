<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Prescription;
use App\Notifications\OrderStatusNotification;
use App\Services\OrderPlacer;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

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
            ->action(function () use ($status): void {
                $this->moveOrder($this->getRecord(), $status);
                $this->refreshFormData(['status']);
            }))->values()->all();
    }

    private function moveOrder(Order $order, string $status): void
    {
        if (! $order->canMoveTo($status)) {
            Notification::make()->title('لا يمكن نقل الطلب إلى هذه الحالة.')->danger()->send();

            return;
        }

        $order->update([
            'status' => $status,
            'cancelled_at' => $status === 'cancelled' ? now() : $order->cancelled_at,
            'completed_at' => $status === 'completed' ? now() : $order->completed_at,
        ]);

        // Cancel frees the held units; completion also takes them out of the branch stock.
        if (in_array($status, ['cancelled', 'completed'], true)) {
            app(OrderPlacer::class)->release($order, consume: $status === 'completed');
        }

        $order->customer->notify(new OrderStatusNotification($order));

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
                TextEntry::make('subtotal')->label('الإجمالي')->formatStateUsing(fn (int $state, Order $record): string => self::money($state, $record)),
                TextEntry::make('deposit_amount')->label('العربون')->formatStateUsing(fn (int $state, Order $record): string => self::money($state, $record)),
                TextEntry::make('is_estimated')->label('السعر')->formatStateUsing(fn (bool $state): string => $state ? 'تقديري: يؤكد الفني سعر العدسة' : 'نهائي')->columnSpanFull(),
            ]),
            Section::make('القطع')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product_name')->label('الإطار')->formatStateUsing(fn ($state, $record): string => "{$state} - {$record->color_name} ({$record->sku})"),
                    TextEntry::make('quantity')->label('الكمية'),
                    TextEntry::make('lens_name')->label('العدسة')->placeholder('إطار فقط')->formatStateUsing(fn ($state, $record): string => $state.($record->addons ? ' + '.collect($record->addons)->pluck('name')->implode('، ') : '')),
                    TextEntry::make('rx_mode')->label('الوصفة')->helperText(fn ($record): ?string => $record->prescriptionRecord ? 'حالتها: '.Prescription::STATUSES[$record->prescriptionRecord->status] : null)->formatStateUsing(fn (string $state): string => match ($state) {
                        'manual' => 'أدخلها العميل (يراجعها الفني)',
                        'saved' => 'وصفة محفوظة',
                        'later' => 'ستُرسل لاحقًا',
                        default => 'لا يوجد',
                    }),
                ]),
            ]),
        ]);
    }

    private static function money(int $amount, Order $order): string
    {
        return number_format($amount / 10 ** $order->currency_decimals, $order->currency_decimals).' '.$order->currency_code;
    }
}

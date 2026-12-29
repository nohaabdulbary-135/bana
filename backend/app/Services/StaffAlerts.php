<?php

namespace App\Services;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\StaffOrderNotification;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Bell notifications in the dashboard for what needs a staff member: a new or cancelled order, a customer message,
 * a prescription to review. Each goes only to the staff who may open it (same rules as the screens).
 * A new order and orders left pending also go by email and WhatsApp (StaffOrderNotification), after the response.
 * Texts carry no medical data and no message body. Sent immediately (no queue worker is guaranteed on the server),
 * and a failure here never fails the customer's request.
 */
class StaffAlerts
{
    public function orderPlaced(Order $order): void
    {
        $recipients = $this->orderStaff($order);

        $this->sendOutside($recipients, fn () => new StaffOrderNotification(
            title: "طلب جديد {$order->number}",
            body: 'وصل طلب جديد بانتظار تأكيد التوفر. الفرع: '.$order->branch->name,
            url: OrderResource::getUrl('view', ['record' => $order]),
            template: 'new_order',
            params: [$order->number, $order->branch->name],
        ));

        $this->send(
            $recipients,
            fn () => Notification::make()
                ->title("طلب جديد {$order->number}")
                ->body('الفرع: '.$order->branch->name)
                ->icon('heroicon-o-shopping-bag')
                ->iconColor('success')
                ->actions([$this->open(OrderResource::getUrl('view', ['record' => $order]))]),
        );
    }

    public function orderCancelledByCustomer(Order $order): void
    {
        $this->send(
            $this->orderStaff($order),
            fn () => Notification::make()
                ->title("ألغى العميل الطلب {$order->number}")
                ->body('الفرع: '.$order->branch->name.($order->paidAmount() > 0 ? '. دفع العميل '.$order->money($order->paidAmount()).' ويجب إعادته.' : ''))
                ->icon('heroicon-o-x-circle')
                ->iconColor('warning')
                ->actions([$this->open(OrderResource::getUrl('view', ['record' => $order]))]),
        );
    }

    public function paymentReceived(Payment $payment): void
    {
        $order = $payment->order;
        // Paid after a cancellation, or twice: someone has to give it back.
        $extra = $order->status === 'cancelled' || $order->paidAmount() > $order->total();

        $this->send(
            $this->orderStaff($order),
            fn () => Notification::make()
                ->title(($extra ? 'مبلغ يجب إعادته للعميل، الطلب ' : 'دفع العميل للطلب ').$order->number)
                ->body($order->money($payment->amount).' - '.$payment->methodLabel())
                ->icon('heroicon-o-credit-card')
                ->iconColor($extra ? 'danger' : 'success')
                ->actions([$this->open(OrderResource::getUrl('view', ['record' => $order]))]),
        );
    }

    /**
     * The provider took a different amount or currency than asked. It is not counted as paid until staff settle it.
     */
    public function paymentMismatch(Payment $payment): void
    {
        $order = $payment->order;

        $this->send(
            $this->orderStaff($order),
            fn () => Notification::make()
                ->title("دفعة لا تطابق المطلوب، الطلب {$order->number}")
                ->body('المطلوب '.$order->money($payment->amount).'. راجع المبلغ في لوحة بوابة الدفع، ثم سجّل الدفعة أو أعدها للعميل.')
                ->icon('heroicon-o-exclamation-triangle')
                ->iconColor('danger')
                ->actions([$this->open(OrderResource::getUrl('view', ['record' => $order]))]),
        );
    }

    /**
     * One summary per staff member of the orders they may see that have waited longer than the set hours,
     * repeated every that many hours while they stay pending.
     *
     * @return int how many orders were reminded about
     */
    public function remindPendingOrders(): int
    {
        $hours = Setting::pendingReminderHours();
        if ($hours === 0) {
            return 0;
        }

        $due = now()->subHours($hours);
        $orders = Order::query()->where('status', 'pending')->where('created_at', '<=', $due)
            ->where(fn (Builder $query) => $query->whereNull('reminded_at')->orWhere('reminded_at', '<=', $due))
            ->oldest()->get();

        if ($orders->isEmpty()) {
            return 0;
        }

        $reminded = collect();

        foreach ($this->staff()->filter(fn (User $user): bool => $user->hasPermission('orders.manage')) as $user) {
            $mine = $orders->filter(fn (Order $order): bool => in_array($user->restrictedBranchId(), [null, $order->branch_id], true));
            if ($mine->isEmpty()) {
                continue;
            }

            $count = $mine->count();
            $numbers = $mine->take(10)->pluck('number')->implode('، ').($count > 10 ? ' وغيرها' : '');
            $title = "طلبات معلقة بانتظار التأكيد: {$count}";
            $url = OrderResource::getUrl('index');

            $this->send(collect([$user]), fn () => Notification::make()
                ->title($title)
                ->body($numbers)
                ->icon('heroicon-o-clock')
                ->iconColor('warning')
                ->actions([$this->open($url)]));
            $this->sendOutside(collect([$user]), fn () => new StaffOrderNotification(
                title: $title,
                body: "هذه الطلبات تنتظر أكثر من {$hours} ساعة: {$numbers}",
                url: $url,
                template: 'pending_orders',
                params: [(string) $count, $numbers],
            ));

            $reminded = $reminded->merge($mine->modelKeys());
        }

        $reminded = $reminded->unique();
        Order::query()->whereKey($reminded->all())->update(['reminded_at' => now()]);

        return $reminded->count();
    }

    /**
     * Only on the first unread customer message, so a burst of messages makes one alert, not one each.
     */
    public function customerMessage(Conversation $conversation): void
    {
        $unread = $conversation->messages()->where('sender', 'customer')->whereNull('read_at')->count();
        if ($unread !== 1) {
            return;
        }

        $recipients = $conversation->assigned_to
            ? $this->staff()->filter(fn (User $user): bool => $user->id === $conversation->assigned_to && $user->canAccessConversation($conversation))
            : $this->staff()->filter(fn (User $user): bool => $user->hasPermission('chat.reply_all'));

        $this->send(
            $recipients,
            fn () => Notification::make()
                ->title('رسالة جديدة إلى '.(Conversation::TOPICS[$conversation->topic] ?? 'الفريق'))
                ->body('من '.($conversation->customer->name ?: 'عميل'))
                ->icon('heroicon-o-chat-bubble-left-right')
                ->iconColor('info')
                ->actions([$this->open(ConversationResource::getUrl('view', ['record' => $conversation]))]),
        );
    }

    public function prescriptionSubmitted(Prescription $prescription): void
    {
        $this->send(
            $this->staff()->filter(fn (User $user): bool => $user->hasPermission('prescriptions.review_all')),
            fn () => Notification::make()
                ->title('وصفة جديدة بانتظار المراجعة')
                ->body('رقم الوصفة: '.$prescription->id)
                ->icon('heroicon-o-document-text')
                ->iconColor('primary')
                ->actions([$this->open(PrescriptionResource::getUrl('view', ['record' => $prescription]))]),
        );
    }

    /**
     * Email and WhatsApp, after the response is sent so a slow mail server never delays the customer's order.
     * One failure never stops the others.
     *
     * @param  Collection<int, User>  $recipients
     * @param  callable(): StaffOrderNotification  $build
     */
    private function sendOutside(Collection $recipients, callable $build): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        try {
            $notification = $build();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        defer(function () use ($recipients, $notification): void {
            foreach ($recipients as $user) {
                try {
                    $user->notifyNow($notification);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /**
     * @return Collection<int, User>
     */
    private function orderStaff(Order $order): Collection
    {
        return $this->staff()->filter(fn (User $user): bool => $user->hasPermission('orders.manage')
            && in_array($user->restrictedBranchId(), [null, $order->branch_id], true));
    }

    /**
     * @return Collection<int, User>
     */
    private function staff(): Collection
    {
        return User::query()->where('is_active', true)->with('role')->get();
    }

    private function open(string $url): Action
    {
        return Action::make('open')->label('فتح')->button()->url($url)->markAsRead();
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  callable(): Notification  $build
     */
    private function send(Collection $recipients, callable $build): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        try {
            $message = $build()->toDatabase();
            $recipients->each(fn (User $user) => $user->notifyNow($message));
        } catch (Throwable $e) {
            report($e);
        }
    }
}

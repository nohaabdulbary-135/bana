<?php

namespace App\Services;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Bell notifications in the dashboard for what needs a staff member: a new or cancelled order, a customer message,
 * a prescription to review. Each goes only to the staff who may open it (same rules as the screens).
 * Texts carry no medical data and no message body. Sent immediately (no queue worker is guaranteed on the server),
 * and a failure here never fails the customer's request.
 */
class StaffAlerts
{
    public function orderPlaced(Order $order): void
    {
        $this->send(
            $this->orderStaff($order),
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
                ->body('الفرع: '.$order->branch->name)
                ->icon('heroicon-o-x-circle')
                ->iconColor('warning')
                ->actions([$this->open(OrderResource::getUrl('view', ['record' => $order]))]),
        );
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

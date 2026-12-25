<?php

namespace App\Notifications;

use App\Models\Payment;

class PaymentReceivedNotification extends CustomerNotification
{
    public function __construct(public readonly Payment $payment) {}

    public function toPush(object $notifiable): array
    {
        $order = $this->payment->order;

        return [
            'title' => "طلب {$order->number}",
            'body' => 'استلمنا دفعتك بمبلغ '.$order->money($this->payment->amount).'.',
            'data' => ['type' => 'order', 'number' => $order->number],
        ];
    }
}

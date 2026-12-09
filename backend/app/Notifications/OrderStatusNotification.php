<?php

namespace App\Notifications;

use App\Models\Order;

class OrderStatusNotification extends CustomerNotification
{
    private const MESSAGES = [
        'pending' => 'استلمنا طلبك وسنؤكد توفر القطع قريبًا.',
        'confirmed' => 'تم تأكيد توفر القطع في الفرع.',
        'preparing' => 'بدأنا تجهيز طلبك.',
        'ready' => 'طلبك جاهز.',
        'completed' => 'تم تسليم طلبك، نشكرك على ثقتك.',
        'cancelled' => 'تم إلغاء طلبك.',
    ];

    public function __construct(public readonly Order $order) {}

    public function toPush(object $notifiable): array
    {
        return [
            'title' => "طلب {$this->order->number}",
            'body' => self::MESSAGES[$this->order->status] ?? Order::STATUSES[$this->order->status],
            'data' => ['type' => 'order', 'number' => $this->order->number],
        ];
    }
}

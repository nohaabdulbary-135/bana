<?php

namespace App\Notifications;

use App\Notifications\Channels\ExpoPushChannel;
use Illuminate\Notifications\Notification;

/**
 * Base of every message to a customer: stored in their in-app inbox and pushed to their devices.
 * Sent synchronously on purpose (no queue worker is guaranteed on the server); the push channel is best effort.
 */
abstract class CustomerNotification extends Notification
{
    /**
     * @return array{title: string, body: string, data?: array<string, mixed>}
     */
    abstract public function toPush(object $notifiable): array;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', ExpoPushChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toPush($notifiable);
    }
}

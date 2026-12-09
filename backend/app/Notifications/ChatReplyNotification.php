<?php

namespace App\Notifications;

/**
 * A reply from the team. The text is never copied into the notification (it may be medical).
 */
class ChatReplyNotification extends CustomerNotification
{
    public function toPush(object $notifiable): array
    {
        return [
            'title' => 'رد جديد من الفريق',
            'body' => 'وصلك رد على محادثتك، افتح التطبيق لقراءته.',
            'data' => ['type' => 'chat'],
        ];
    }
}

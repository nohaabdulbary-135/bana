<?php

namespace App\Notifications;

/**
 * A reply from the team. The text is never copied into the notification (it may be medical).
 * `topic` (technician|doctor) and `staff` (the chosen person, if any) tell the app which thread to open.
 */
class ChatReplyNotification extends CustomerNotification
{
    public function __construct(public readonly string $topic, public readonly ?int $staffId = null) {}

    public function toPush(object $notifiable): array
    {
        return [
            'title' => 'رد جديد من الفريق',
            'body' => 'وصلك رد على محادثتك، افتح التطبيق لقراءته.',
            'data' => ['type' => 'chat', 'topic' => $this->topic, ...($this->staffId ? ['staff' => $this->staffId] : [])],
        ];
    }
}

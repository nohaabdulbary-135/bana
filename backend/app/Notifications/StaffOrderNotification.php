<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An order alert sent outside the dashboard (the bell is separate, see StaffAlerts): email and WhatsApp, each
 * switched on or off in «الإعدادات العامة». Holds no customer or medical data: order numbers and branch only.
 */
class StaffOrderNotification extends Notification
{
    /**
     * @param  string  $template  key of the approved WhatsApp template in config('services.whatsapp.templates')
     * @param  list<string>  $params  the template's body variables, in order
     */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $template,
        public readonly array $params,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return array_values(array_filter([
            Setting::emailAlerts() ? 'mail' : null,
            Setting::whatsAppAlerts() ? WhatsAppChannel::class : null,
        ]));
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->view('mail.staff-alert', ['title' => $this->title, 'body' => $this->body, 'url' => $this->url]);
    }

    /**
     * @return array{template: string|null, params: list<string>}
     */
    public function toWhatsApp(User $notifiable): array
    {
        return ['template' => config("services.whatsapp.templates.{$this->template}"), 'params' => $this->params];
    }
}

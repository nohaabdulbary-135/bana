<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends an approved template message through Meta's WhatsApp Cloud API (the provider fixed in SRS §8).
 * Does nothing until the company's account is configured (WHATSAPP_* in .env) and the staff member has a phone.
 * Best effort: a failure is logged without the number or the token and never breaks the caller.
 */
class WhatsAppChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $config = config('services.whatsapp');
        $phone = $notifiable->phone ?? null;

        if (blank($config['token']) || blank($config['phone_number_id']) || blank($phone) || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        /** @var array{template: string|null, params: list<string>} $message */
        $message = $notification->toWhatsApp($notifiable);

        if (blank($message['template'])) {
            return;
        }

        try {
            Http::timeout(5)->withToken($config['token'])->acceptJson()
                ->post("https://graph.facebook.com/{$config['version']}/{$config['phone_number_id']}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => ltrim($phone, '+'),
                    'type' => 'template',
                    'template' => [
                        'name' => $message['template'],
                        'language' => ['code' => $config['language']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(fn (string $text): array => ['type' => 'text', 'text' => $text], $message['params']),
                        ]],
                    ],
                ])->throw();
        } catch (\Throwable $e) {
            Log::warning('WhatsApp message failed.', ['exception' => $e::class]);
        }
    }
}

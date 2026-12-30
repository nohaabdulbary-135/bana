<?php

namespace App\Notifications\Channels;

use App\Exceptions\OtpDeliveryFailed;
use App\Notifications\OtpNotification;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends a login code on WhatsApp with Meta's Cloud API, as a template of the «authentication» category with a
 * «copy code» button. Its wording is Meta's own; only the code is ours, given once for the text and once for the button.
 * Unlike the staff alerts, a failure is thrown: the customer is waiting for the code and must be told.
 * Neither the phone number nor the code is ever logged (SRS §8).
 */
class WhatsAppCodeChannel
{
    public static function isConfigured(): bool
    {
        $config = config('services.whatsapp');

        return filled($config['token']) && filled($config['phone_number_id']) && filled($config['templates']['login_code']);
    }

    public function send(object $notifiable, OtpNotification $notification): void
    {
        $config = config('services.whatsapp');
        $code = [['type' => 'text', 'text' => $notification->code]];

        try {
            $response = Http::connectTimeout(5)->timeout(10)->acceptJson()->withToken($config['token'])
                ->post("https://graph.facebook.com/{$config['version']}/{$config['phone_number_id']}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => ltrim($notifiable->routeNotificationFor('otp'), '+'),
                    'type' => 'template',
                    'template' => [
                        'name' => $config['templates']['login_code'],
                        'language' => ['code' => $config['language']],
                        'components' => [
                            ['type' => 'body', 'parameters' => $code],
                            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => $code],
                        ],
                    ],
                ]);
        } catch (Throwable $e) {
            OtpDeliveryFailed::log(['channel' => 'whatsapp', 'exception' => $e::class]);
        }

        if ($response->failed() || blank($response->json('messages.0.id'))) {
            // Meta's codes are looked up in its docs; its text may quote the number.
            OtpDeliveryFailed::log(['channel' => 'whatsapp', 'http' => $response->status(), 'code' => $response->json('error.code'), 'subcode' => $response->json('error.error_subcode')]);
        }
    }
}

<?php

namespace App\Notifications\Channels;

use App\Exceptions\OtpDeliveryFailed;
use App\Notifications\OtpNotification;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Texts a login code through Taqnyat (POST /v1/messages, https://dev.taqnyat.sa/ar/doc/sms/).
 * With a template name set, only the code is sent and Taqnyat fills in the registered text; without one the
 * whole text is sent. A failure is thrown: the customer is waiting for the code and must be told.
 * Neither the phone number nor the code is ever logged (SRS §8).
 */
class TaqnyatSmsChannel
{
    private const URL = 'https://api.taqnyat.sa/v1/messages';

    public static function isConfigured(): bool
    {
        return filled(config('services.taqnyat.token')) && filled(config('services.taqnyat.sender'));
    }

    public function send(object $notifiable, OtpNotification $notification): void
    {
        $config = config('services.taqnyat');

        try {
            $response = Http::connectTimeout(5)->timeout(10)->acceptJson()->withToken($config['token'])->post(self::URL, [
                'sender' => $config['sender'],
                'recipients' => [ltrim($notifiable->routeNotificationFor('otp'), '+')],
                ...filled($config['template'])
                    ? ['templateName' => $config['template'], 'variables' => [$config['template_variable'] => $notification->code]]
                    : ['body' => $notification->toSms()],
            ]);
        } catch (Throwable $e) {
            OtpDeliveryFailed::log(['exception' => $e::class]);
        }

        // The lists come back as text, such as "[]" or "[966500000000,]".
        $rejected = preg_match('/\d/', json_encode($response->json('rejected')) ?: '') === 1;

        if ($response->failed() || $response->json('statusCode', 201) >= 400 || $rejected) {
            OtpDeliveryFailed::log([
                'http' => $response->status(),
                'code' => $response->json('statusCode'),
                // Says why (no balance, inactive sender name). Long numbers are cut out in case it quotes the phone.
                'reason' => $rejected ? 'rejected' : preg_replace('/\d{6,}/', '…', (string) json_encode($response->json('message'), JSON_UNESCAPED_UNICODE)),
            ]);
        }
    }
}

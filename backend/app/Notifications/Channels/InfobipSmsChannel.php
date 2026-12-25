<?php

namespace App\Notifications\Channels;

use App\Exceptions\OtpDeliveryFailed;
use App\Models\OtpCode;
use App\Notifications\OtpNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Texts a login code through Infobip (POST /sms/3/messages).
 * Unlike the staff alerts, a failure is thrown: the customer is waiting for the code and must be told.
 * Neither the phone number nor the code is ever logged (SRS §8).
 */
class InfobipSmsChannel
{
    /** Status groups in Infobip's reply that mean the message will not arrive: undeliverable, expired, rejected. */
    private const FAILED_GROUPS = [2, 4, 5];

    public static function isConfigured(): bool
    {
        $config = config('services.infobip');

        return filled($config['base_url']) && filled($config['api_key']) && filled($config['sender']);
    }

    public function send(object $notifiable, OtpNotification $notification): void
    {
        $config = config('services.infobip');
        // The portal shows the address without https://.
        $host = preg_replace('#^https?://#', '', rtrim($config['base_url'], '/'));

        try {
            $response = Http::connectTimeout(5)->timeout(10)->acceptJson()
                ->withToken($config['api_key'], 'App')
                ->post("https://{$host}/sms/3/messages", [
                    'messages' => [[
                        'sender' => $config['sender'],
                        'destinations' => [['to' => ltrim($notifiable->routeNotificationFor('otp'), '+')]],
                        'content' => ['text' => $notification->toSms()],
                        // A code that arrives after it expired only confuses the customer.
                        'options' => ['validityPeriod' => ['amount' => OtpCode::VALID_MINUTES, 'timeUnit' => 'MINUTES']],
                    ]],
                ]);
        } catch (Throwable $e) {
            $this->fail(['exception' => $e::class]);
        }

        $status = $response->json('messages.0.status');

        if ($response->failed() || in_array($status['groupId'] ?? null, self::FAILED_GROUPS, true)) {
            $this->fail(['http' => $response->status(), 'status' => $status['name'] ?? null]);
        }
    }

    /**
     * @param  array<string, int|string|null>  $context
     */
    private function fail(array $context): never
    {
        Log::error('Login code SMS failed.', $context);

        throw new OtpDeliveryFailed('Login code SMS failed.');
    }
}

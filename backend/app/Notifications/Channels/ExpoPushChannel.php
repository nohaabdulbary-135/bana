<?php

namespace App\Notifications\Channels;

use App\Models\Customer;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends a notification's title/body to the customer's devices through Expo's push service.
 * Best effort: the in-app inbox is the source of truth, so a push failure never breaks the action that caused it.
 */
class ExpoPushChannel
{
    public const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    public function send(Customer $notifiable, Notification $notification): void
    {
        $tokens = $notifiable->pushTokens()->pluck('token');

        if ($tokens->isEmpty() || ! method_exists($notification, 'toPush')) {
            return;
        }

        /** @var array{title: string, body: string, data?: array<string, mixed>} $message */
        $message = $notification->toPush($notifiable);

        try {
            $response = Http::timeout(3)->acceptJson()->post(self::ENDPOINT, $tokens->map(fn (string $token): array => [
                'to' => $token,
                'title' => $message['title'],
                'body' => $message['body'],
                'data' => $message['data'] ?? [],
                'sound' => 'default',
            ])->all());

            // Expo answers one ticket per message, in order; uninstalled apps come back as DeviceNotRegistered.
            $dead = collect($response->json('data', []))
                ->filter(fn (mixed $ticket): bool => data_get($ticket, 'details.error') === 'DeviceNotRegistered')
                ->keys()->map(fn (int $index): ?string => $tokens->get($index))->filter();

            if ($dead->isNotEmpty()) {
                $notifiable->pushTokens()->whereIn('token', $dead->all())->delete();
            }
        } catch (\Throwable $e) {
            // Never log the message text: it can mention an order or a prescription.
            Log::warning('Expo push failed.', ['exception' => $e::class]);
        }
    }
}

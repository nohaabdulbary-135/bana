<?php

namespace App\Notifications\Channels;

use App\Models\Customer;
use App\Models\PushToken;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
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
        if (! method_exists($notification, 'toPush')) {
            return;
        }

        $this->deliver($notifiable->pushTokens()->pluck('token'), $notification->toPush($notifiable));
    }

    /**
     * One message to up to 100 devices; tokens of uninstalled apps are dropped.
     *
     * @param  Collection<int, string>  $tokens
     * @param  array{title: string, body: string, data?: array<string, mixed>}  $message
     */
    public function deliver(Collection $tokens, array $message): void
    {
        if ($tokens->isEmpty()) {
            return;
        }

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
                PushToken::whereIn('token', $dead->all())->delete();
            }
        } catch (\Throwable $e) {
            // Never log the message text: it can mention an order or a prescription.
            Log::warning('Expo push failed.', ['exception' => $e::class]);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Broadcast;
use App\Models\Customer;
use App\Models\PushToken;
use App\Notifications\Channels\ExpoPushChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An offer goes to every customer's in-app inbox, and to the phones of those who asked for offers.
 *
 * shortcut: sent within the dashboard request (no queue worker is guaranteed); move to a queue when the
 * customer base reaches the tens of thousands.
 */
class BroadcastSender
{
    public function send(Broadcast $broadcast): void
    {
        set_time_limit(0);

        $data = $broadcast->opens_sale ? ['type' => 'offers'] : ['type' => 'general'];
        $payload = json_encode(['title' => $broadcast->title, 'body' => $broadcast->body, 'data' => $data], JSON_UNESCAPED_UNICODE);
        $morph = (new Customer)->getMorphClass();
        $now = now();
        $recipients = 0;

        Customer::query()->whereNull('deleted_at')->select('id')->chunkById(500, function ($customers) use (&$recipients, $payload, $morph, $now): void {
            DB::table('notifications')->insert($customers->map(fn (Customer $customer): array => [
                'id' => (string) Str::uuid(),
                'type' => Broadcast::class,
                'notifiable_type' => $morph,
                'notifiable_id' => $customer->id,
                'data' => $payload,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
            $recipients += $customers->count();
        });

        $devices = 0;
        PushToken::query()
            ->whereIn('customer_id', Customer::query()->whereNull('deleted_at')->where('offers_opt_in', true)->select('id'))
            // Expo takes at most 100 messages in one request.
            ->chunkById(100, function ($tokens) use (&$devices, $broadcast, $data): void {
                app(ExpoPushChannel::class)->deliver($tokens->pluck('token'), ['title' => $broadcast->title, 'body' => $broadcast->body, 'data' => $data]);
                $devices += $tokens->count();
            });

        $broadcast->update(['recipients' => $recipients, 'devices' => $devices]);
    }
}

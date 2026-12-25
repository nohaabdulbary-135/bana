<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Notifications\PaymentReceivedNotification;
use App\Payments\Gateways;
use App\Payments\PaymentGatewayFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Online payments of an order. A payment counts only after the provider itself confirms it to our server: what the
 * browser, the app or the webhook's body says is never trusted.
 */
class OnlinePayments
{
    /** Attempts the provider still leaves open after this long will not be paid any more. */
    private const GIVE_UP_HOURS = 24;

    /**
     * Open a payment for what the order asks for now. Returns the provider's page, or null when nothing is due.
     *
     * @throws PaymentGatewayFailed
     */
    public function start(Order $order, PaymentMethod $method, bool $native): ?string
    {
        // The customer may have just paid in another tab.
        $this->check($order);
        $order->refresh();

        $amount = $order->dueNow();
        if ($amount === 0) {
            return null;
        }

        $payment = $order->payments()->create([
            'amount' => $amount,
            'method' => $method->key,
            'status' => 'pending',
            'provider' => $method->provider,
        ]);

        try {
            $charge = Gateways::get($method->provider)->start($payment, route('payments.return', ['provider' => $method->provider, 'target' => $native ? 'app' : 'web']));
        } catch (PaymentGatewayFailed $e) {
            $payment->update(['status' => 'failed']);

            throw $e;
        }

        $payment->update(['provider_reference' => $charge->reference]);

        return $charge->url;
    }

    /** Ask the provider about every open attempt of an order. */
    public function check(Order $order): void
    {
        $order->payments()->where('status', 'pending')->whereNotNull('provider_reference')->get()
            ->each(fn (Payment $payment) => $this->confirm($payment));
    }

    /** Attempts whose confirmation never reached us (the customer closed the page and the webhook was lost). */
    public function checkOpen(): int
    {
        $open = Payment::query()->where('status', 'pending')->whereNotNull('provider_reference')
            ->where('created_at', '<=', now()->subMinutes(2))->oldest()->limit(50)->get();

        foreach ($open as $payment) {
            if ($this->confirm($payment) === 'pending' && $payment->created_at->lte(now()->subHours(self::GIVE_UP_HOURS))) {
                $payment->update(['status' => 'failed']);
            }
        }

        return $open->count();
    }

    /**
     * Ask the provider and settle the row. Safe to repeat: the row is locked and a paid row never changes.
     *
     * @return string|null the row's status, or null when the provider could not answer
     */
    public function confirm(Payment $payment): ?string
    {
        try {
            $result = Gateways::get($payment->provider)->fetch($payment);
        } catch (PaymentGatewayFailed) {
            return null;
        }

        $settled = DB::transaction(function () use ($payment, $result): bool {
            $fresh = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($fresh->status === 'paid' || $result->status === 'pending') {
                return false;
            }

            if ($result->status === 'paid' && ($result->amount !== $fresh->amount || $result->currency !== $fresh->order->currency_code)) {
                Log::critical('Online payment does not match what was asked for.', ['payment_id' => $fresh->id]);

                return false;
            }

            // Money that was taken is always recorded, even when the order was cancelled or paid twice meanwhile:
            // staff then see it and give it back.
            $fresh->update(['status' => $result->status, 'paid_at' => $result->status === 'paid' ? now() : null]);

            return $result->status === 'paid';
        });

        $payment->refresh();

        if ($settled) {
            $payment->order->customer->notify(new PaymentReceivedNotification($payment));
            app(StaffAlerts::class)->paymentReceived($payment);
        }

        return $payment->status;
    }
}

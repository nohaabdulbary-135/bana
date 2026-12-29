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

    /** A second tap on «pay» this soon reopens the same page. shortcut: assumes Tap keeps a page open this long. */
    private const REUSE_MINUTES = 10;

    /**
     * Open a payment for what the order asks for now. Returns the provider's page, or null when nothing is due.
     *
     * @throws PaymentGatewayFailed
     */
    public function start(Order $order, PaymentMethod $method, bool $native): ?string
    {
        // The customer may have just paid in another tab.
        $this->check($order);

        $failure = null;

        // The order stays locked while the page is opened, so two quick taps or two tabs never open two charges
        // for the same amount: the second one waits, then gets the first one's page.
        $url = DB::transaction(function () use ($order, $method, $native, &$failure): ?string {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $open = $order->payments()->where('status', 'pending')->where('method', $method->key)->whereNotNull('provider_url')
                ->where('created_at', '>', now()->subMinutes(self::REUSE_MINUTES))->latest('id')->first();
            if ($open !== null) {
                return $open->provider_url;
            }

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
                // Kept (not rolled back) so the attempt stays in the ledger.
                $payment->update(['status' => 'failed']);
                $failure = $e;

                return null;
            }

            $payment->update(['provider_reference' => $charge->reference, 'provider_url' => $charge->url]);

            return $charge->url;
        });

        if ($failure !== null) {
            throw $failure;
        }

        return $url;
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

        $settled = DB::transaction(function () use ($payment, $result): ?string {
            $fresh = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            // A row given up on can still turn out paid; a paid or reviewed one is settled for good.
            if (in_array($fresh->status, ['paid', 'review'], true) || $result->status === 'pending') {
                return null;
            }

            if ($result->status === 'paid' && ($result->amount !== $fresh->amount || $result->currency !== $fresh->order->currency_code)) {
                // Money was taken but not what we asked for: never counted, never given up on, always shown to staff.
                Log::critical('Online payment does not match what was asked for.', ['payment_id' => $fresh->id]);
                $fresh->update(['status' => 'review']);

                return 'review';
            }

            // Money that was taken is always recorded, even when the order was cancelled or paid twice meanwhile:
            // staff then see it and give it back.
            $fresh->update(['status' => $result->status, 'paid_at' => $result->status === 'paid' ? now() : null]);

            return $result->status;
        });

        $payment->refresh();

        if ($settled === 'paid') {
            $payment->order->customer->notify(new PaymentReceivedNotification($payment));
            app(StaffAlerts::class)->paymentReceived($payment);
        } elseif ($settled === 'review') {
            app(StaffAlerts::class)->paymentMismatch($payment);
        }

        return $payment->status;
    }
}

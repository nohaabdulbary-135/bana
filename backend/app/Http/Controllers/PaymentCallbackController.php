<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\OnlinePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where a payment provider sends the customer, and its own server, after a payment. Both are public, so they only
 * name a payment we already know; its result is then asked from the provider.
 */
class PaymentCallbackController extends Controller
{
    /** The field each provider puts its payment id in: [browser return, webhook]. */
    private const FIELDS = ['tap' => ['tap_id', 'id']];

    public function back(Request $request, OnlinePayments $payments, string $provider, string $target): RedirectResponse
    {
        $payment = $this->payment($provider, $request->query(self::FIELDS[$provider][0]));
        if ($payment !== null) {
            $payments->confirm($payment);
        }

        $path = $payment !== null ? 'order/'.$payment->order->number.'?paid=1' : 'orders';

        return redirect()->away(($target === 'app' ? 'bana://' : rtrim(config('bana.web_url'), '/').'/').$path);
    }

    public function webhook(Request $request, OnlinePayments $payments, string $provider): Response
    {
        $payment = $this->payment($provider, $request->input(self::FIELDS[$provider][1]));

        // Not answered by the provider just now: an error makes it send the notice again.
        abort_if($payment !== null && $payments->confirm($payment) === null, 503);

        return response()->noContent();
    }

    private function payment(string $provider, mixed $reference): ?Payment
    {
        return is_string($reference) && $reference !== ''
            ? Payment::where('provider', $provider)->where('provider_reference', $reference)->first()
            : null;
    }
}

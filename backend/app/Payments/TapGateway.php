<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tap Payments, redirect flow (developers.tap.company/docs/redirect): the customer pays on Tap's page, so card
 * numbers never reach us. Customer details are never logged.
 */
class TapGateway implements PaymentGateway
{
    private const URL = 'https://api.tap.company/v2/charges/';

    /** Tap's source id for each of our method keys. «installement» is Tap's own spelling. */
    private const SOURCES = [
        'apple_pay' => 'src_apple_pay',
        'mada' => 'src_sa.mada',
        'card' => 'src_card',
        'tamara' => 'src_tamara',
        'tabby' => 'src_tabby.installement',
    ];

    /** Final failures. Anything else that is not CAPTURED is still open. */
    private const FAILED = ['ABANDONED', 'CANCELLED', 'FAILED', 'DECLINED', 'RESTRICTED', 'VOID', 'TIMEDOUT'];

    public function isConfigured(): bool
    {
        $key = (string) config('services.tap.secret_key');

        // A test key on the live server would count test-card charges as real money.
        return $key !== '' && ! (app()->isProduction() && str_starts_with($key, 'sk_test_'));
    }

    public function start(Payment $payment, string $returnUrl): StartedCharge
    {
        $order = $payment->order;
        $customer = $order->customer;
        [$first, $last] = array_pad(explode(' ', trim((string) $customer->name), 2), 2, null);
        $webhook = route('api.v1.payments.webhook', ['provider' => 'tap']);

        $charge = $this->call('post', '', array_filter([
            'amount' => round($payment->amount / 10 ** $order->currency_decimals, $order->currency_decimals),
            'currency' => $order->currency_code,
            'customer_initiated' => true,
            'threeDSecure' => true,
            'save_card' => false,
            'description' => "Order {$order->number}",
            'reference' => ['transaction' => "bana-{$payment->id}", 'order' => $order->number, 'idempotent' => "bana-{$payment->id}-{$payment->created_at->timestamp}"],
            'customer' => array_filter([
                'first_name' => $first ?: 'Bana',
                'last_name' => $last,
                // Customers sign in by phone and have no email; Tap may ask for one, so the company's can be set.
                'email' => config('services.tap.customer_email'),
                'phone' => $this->phone($customer->phone),
            ]),
            'merchant' => array_filter(['id' => config('services.tap.merchant_id')]),
            'source' => ['id' => self::SOURCES[$payment->method]],
            // Tap refuses a webhook on localhost.
            'post' => str_starts_with($webhook, 'https://') ? ['url' => $webhook] : null,
            'redirect' => ['url' => $returnUrl],
        ]));

        $url = (string) $charge->json('transaction.url');
        if (blank($charge->json('id')) || ! str_starts_with($url, 'https://')) {
            $this->fail(['status' => $charge->json('status'), 'code' => $charge->json('response.code')]);
        }

        return new StartedCharge($charge->json('id'), $url);
    }

    public function fetch(Payment $payment): ChargeResult
    {
        $charge = $this->call('get', rawurlencode($payment->provider_reference));
        $status = $charge->json('status');

        return new ChargeResult(
            status: match (true) {
                $status === 'CAPTURED' => 'paid',
                in_array($status, self::FAILED, true) => 'failed',
                default => 'pending',
            },
            amount: (int) round((float) $charge->json('amount') * 10 ** $payment->order->currency_decimals),
            currency: (string) $charge->json('currency'),
        );
    }

    /**
     * @return array{country_code: int, number: int}|null
     */
    private function phone(string $phone): ?array
    {
        // Saved as E.164 without a separator; only the business's own country code can be split off safely.
        $country = config('bana.phone.default_country');
        $digits = ltrim($phone, '+');

        return str_starts_with($digits, $country) ? ['country_code' => (int) $country, 'number' => (int) substr($digits, strlen($country))] : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function call(string $method, string $path, array $data = []): Response
    {
        try {
            $response = Http::connectTimeout(5)->timeout(15)->acceptJson()->withToken(config('services.tap.secret_key'))
                ->{$method}(rtrim(self::URL.$path, '/'), $data);
        } catch (Throwable $e) {
            $this->fail(['exception' => $e::class]);
        }

        if ($response->failed()) {
            $this->fail(['http' => $response->status(), 'code' => $response->json('errors.0.code')]);
        }

        return $response;
    }

    /**
     * @param  array<string, int|string|null>  $context
     */
    private function fail(array $context): never
    {
        Log::error('Tap request failed.', $context);

        throw new PaymentGatewayFailed('Tap request failed.');
    }
}

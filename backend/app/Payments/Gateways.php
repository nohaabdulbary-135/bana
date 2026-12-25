<?php

namespace App\Payments;

/**
 * The online payment providers, by the name stored in payment_methods.provider and payments.provider.
 */
class Gateways
{
    private const PROVIDERS = ['tap' => TapGateway::class];

    public static function get(string $provider): PaymentGateway
    {
        return app(self::PROVIDERS[$provider]);
    }

    /**
     * @return list<string>
     */
    public static function configured(): array
    {
        return array_values(array_filter(array_keys(self::PROVIDERS), fn (string $name): bool => self::get($name)->isConfigured()));
    }
}

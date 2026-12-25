<?php

namespace App\Payments;

final readonly class ChargeResult
{
    /**
     * @param  'paid'|'failed'|'pending'  $status
     * @param  int  $amount  In the currency's smallest unit, like the order.
     */
    public function __construct(public string $status, public int $amount, public string $currency) {}
}

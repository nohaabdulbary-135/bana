<?php

namespace App\Payments;

use App\Models\Payment;

/**
 * One online payment provider (SRS §6). Another provider is another class listed in Gateways.
 */
interface PaymentGateway
{
    /** Whether its keys are set. Its payment methods stay hidden from customers until they are. */
    public function isConfigured(): bool;

    /**
     * Open a payment for a pending row and return where the customer pays it.
     *
     * @throws PaymentGatewayFailed
     */
    public function start(Payment $payment, string $returnUrl): StartedCharge;

    /**
     * Ask the provider itself what happened to a payment.
     *
     * @throws PaymentGatewayFailed
     */
    public function fetch(Payment $payment): ChargeResult;
}

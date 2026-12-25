<?php

namespace App\Payments;

final readonly class StartedCharge
{
    public function __construct(public string $reference, public string $url) {}
}

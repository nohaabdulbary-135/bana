<?php

namespace App\Payments;

use RuntimeException;

/** The provider could not be reached or refused the request. Nothing is known about the money. */
class PaymentGatewayFailed extends RuntimeException {}

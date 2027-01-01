<?php

namespace App\Exceptions;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The provider did not accept a login code. Carries no phone number or code, so it is safe to report.
 */
class OtpDeliveryFailed extends RuntimeException
{
    /**
     * @param  array<string, int|string|null>  $context  Never the phone number or the code (SRS §8).
     */
    public static function log(array $context): never
    {
        Log::error('Login code was not sent.', $context);

        throw new self('Login code was not sent.');
    }
}

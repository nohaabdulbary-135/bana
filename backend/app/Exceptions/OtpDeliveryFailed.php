<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The provider did not accept a login code. Carries no phone number or code, so it is safe to report.
 */
class OtpDeliveryFailed extends RuntimeException {}

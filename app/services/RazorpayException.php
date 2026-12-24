<?php

namespace App\Services;

use RuntimeException;

/**
 * A Razorpay problem with a message that is safe to show to the user.
 */
class RazorpayException extends RuntimeException
{
}

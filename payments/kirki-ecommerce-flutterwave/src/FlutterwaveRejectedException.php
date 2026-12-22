<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Flutterwave refuses a request. Nothing changed at Flutterwave.
 */
class FlutterwaveRejectedException extends Exception
{
}

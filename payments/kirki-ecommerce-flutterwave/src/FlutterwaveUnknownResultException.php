<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a Flutterwave request has no clear result. The money may have moved.
 */
class FlutterwaveUnknownResultException extends Exception
{
}

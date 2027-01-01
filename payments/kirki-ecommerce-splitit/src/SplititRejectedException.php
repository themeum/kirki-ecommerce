<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Splitit gives a final answer that refuses a request.
 */
class SplititRejectedException extends Exception
{
}

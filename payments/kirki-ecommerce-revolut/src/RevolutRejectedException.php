<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Revolut gives a final answer that refuses a request.
 */
class RevolutRejectedException extends Exception
{
}

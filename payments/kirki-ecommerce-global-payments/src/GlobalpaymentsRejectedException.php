<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Global Payments gives a final answer that refuses a request.
 */
class GlobalpaymentsRejectedException extends Exception
{
}

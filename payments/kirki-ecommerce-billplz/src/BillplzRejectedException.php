<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Billplz gives a final answer that refuses a request.
 */
class BillplzRejectedException extends Exception
{
}

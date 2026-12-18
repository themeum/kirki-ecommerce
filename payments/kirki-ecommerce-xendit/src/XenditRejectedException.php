<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Xendit gives a final answer that refuses a request.
 */
class XenditRejectedException extends Exception
{
}

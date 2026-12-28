<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when PayTabs gives a final answer that refuses a request. The code of the exception is
 * the PayTabs error code.
 */
class PaytabsRejectedException extends Exception
{
}

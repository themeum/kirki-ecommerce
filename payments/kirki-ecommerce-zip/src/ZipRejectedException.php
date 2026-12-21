<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Zip gives a final answer that refuses a request.
 */
class ZipRejectedException extends Exception
{
}

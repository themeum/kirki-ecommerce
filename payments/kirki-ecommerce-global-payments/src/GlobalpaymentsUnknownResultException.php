<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a request has no clear result, so money may have moved.
 */
class GlobalpaymentsUnknownResultException extends Exception
{
}

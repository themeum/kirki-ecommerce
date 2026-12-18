<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a request to Xendit has no clear result. The money may have moved.
 */
class XenditUnknownResultException extends Exception
{
}

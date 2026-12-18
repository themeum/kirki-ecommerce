<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a PayHere request has no clear result. The money may have moved.
 */
class PayhereUnknownResultException extends Exception
{
}

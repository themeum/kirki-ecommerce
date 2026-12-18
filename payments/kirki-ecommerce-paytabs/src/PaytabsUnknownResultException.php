<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a PayTabs request has no clear result. Money may have moved.
 */
class PaytabsUnknownResultException extends Exception
{
}

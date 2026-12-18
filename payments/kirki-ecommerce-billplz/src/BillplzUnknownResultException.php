<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a Billplz request has no clear result. The money may have moved.
 */
class BillplzUnknownResultException extends Exception
{
}

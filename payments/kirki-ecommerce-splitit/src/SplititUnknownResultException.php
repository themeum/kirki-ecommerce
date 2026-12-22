<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when a Splitit request has no clear result. The money may have moved.
 */
class SplititUnknownResultException extends Exception
{
}

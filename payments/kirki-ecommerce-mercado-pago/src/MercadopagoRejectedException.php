<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Mercado Pago gives a final answer that refuses a request.
 */
class MercadopagoRejectedException extends Exception
{
}

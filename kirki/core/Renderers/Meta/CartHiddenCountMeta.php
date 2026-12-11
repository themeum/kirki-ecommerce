<?php

/** Number of cart lines on the next pages of a cart wrapper. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Renderers\Wrapper\CartWrapper;

defined('ABSPATH') || exit;

/** Cart lines not shown yet in the cart wrapper (CartWrapper), for "Show more". */
class CartHiddenCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        if (!isset($options['kirki_ecommerce_cart'])) {
            return null;
        }

        return (string) CartWrapper::hidden_count($options);
    }
}

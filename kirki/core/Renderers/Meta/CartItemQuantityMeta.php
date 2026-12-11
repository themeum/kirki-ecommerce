<?php

/** Quantity of one cart line. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_cart_item (a CartResource line, set by CartItem or GlobalAssetController). */
class CartItemQuantityMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        if (!isset($options['kirki_ecommerce_cart_item']['quantity'])) {
            return null;
        }

        return (string) (int) $options['kirki_ecommerce_cart_item']['quantity'];
    }
}

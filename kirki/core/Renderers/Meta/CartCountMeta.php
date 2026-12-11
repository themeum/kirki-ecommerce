<?php

/** Number of items in the visitor's cart. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_cart (a CartResource array): items_count, else the number of lines. */
class CartCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        if (!isset($options['kirki_ecommerce_cart'])) {
            return null;
        }

        $cart  = $options['kirki_ecommerce_cart'];
        $count = $cart['items_count'] ?? count($cart['items'] ?? []);

        return (string) (int) $count;
    }
}

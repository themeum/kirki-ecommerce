<?php

/** Shipping price renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Reads kirki_ecommerce_cart (a CartResource array). Shipping is known once the cart has a
 * shipping method (checkout); before that the element keeps its designed text, e.g. "-".
 */
class ShippingPriceMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $cart = $options['kirki_ecommerce_cart'] ?? [];
        if (empty($cart['shipping_method'])) {
            return null;
        }

        $price = $cart['pricing']['display_shipping_amount_money_object']['display'] ?? null;

        return null !== $price ? (string) $price : null;
    }
}

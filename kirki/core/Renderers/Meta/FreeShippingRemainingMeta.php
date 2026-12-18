<?php

/** How much more the shopper needs to spend for free shipping, e.g. "$10.00". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_cart.free_shipping (CartResource). Without it the designed text stays. */
class FreeShippingRemainingMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $amount = $options['kirki_ecommerce_cart']['free_shipping']['display_remaining_money_object']['display'] ?? null;

        return null !== $amount ? (string) $amount : null;
    }
}

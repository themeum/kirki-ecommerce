<?php

/** Cart subtotal renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_cart (a CartResource array). */
class CartSubtotalMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $price = $options['kirki_ecommerce_cart']['pricing']['display_items_subtotal_money_object']['display'] ?? null;

        return null !== $price ? (string) $price : null;
    }
}

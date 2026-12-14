<?php

/** Cart item price renderer: the line's total (unit price times quantity), formatted. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Reads kirki_ecommerce_cart_item (a CartResource line, set by CartItem): its subtotal, after
 * product coupons. Falls back to the unit price (sale price wins) when the line has no subtotal.
 */
class CartItemPriceMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $line    = $options['kirki_ecommerce_cart_item'] ?? [];
        $product = $line['product'] ?? [];
        $price   = $line['display_subtotal_money_object']['display']
            ?? $product['display_sale_price_money_object']['display']
            ?? $product['display_price_money_object']['display']
            ?? null;

        return null !== $price ? (string) $price : null;
    }
}

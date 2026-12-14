<?php

/** Attribute values of one cart line's variant, e.g. "Blue | L | Cotton". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_cart_item.product.attributes. Empty for a product without attributes. */
class CartItemVariantMeta extends EcomMeta
{
    protected const SEPARATOR = ' | ';

    protected function value(array $options): ?string
    {
        if (!isset($options['kirki_ecommerce_cart_item'])) {
            return null;
        }

        $attributes = $options['kirki_ecommerce_cart_item']['product']['attributes'] ?? [];
        $values     = array_map('wp_strip_all_tags', array_map('strval', (array) $attributes));

        return implode(static::SEPARATOR, $values);
    }
}

<?php

/** Regular product price renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class RegularPriceMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);
        if ('regular-price-amount' === $this->type && isset($product['display_price_amount'])) {
            return $product['display_price_amount'];
        }

        return static::regular_price($product);
    }

    /** Formatted regular price from the current product, or null when it is unavailable. */
    public static function regular_price(array $product): ?string
    {
        return isset($product['display_price']) ? (string) $product['display_price'] : null;
    }
}

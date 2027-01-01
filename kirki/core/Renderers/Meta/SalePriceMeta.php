<?php

/** Sale product price renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class SalePriceMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);
        if ('sale-price-amount' === $this->type && isset($product['display_sale_price_amount'])) {
            return $product['display_sale_price_amount'];
        }

        return static::sale_price($product);
    }

    /** Formatted sale price from the current product, or null when it is unavailable. */
    public static function sale_price(array $product): ?string
    {
        return isset($product['display_sale_price']) ? (string) $product['display_sale_price'] : null;
    }
}

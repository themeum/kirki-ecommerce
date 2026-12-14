<?php

/** Percentage saved between a product's regular and sale prices. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class DiscountAmountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);
        if (!$product) {
            return null;
        }

        $regular_price = RegularPriceMeta::regular_price($product);
        $sale_price    = SalePriceMeta::sale_price($product);
        if (!$regular_price || !$sale_price) {
            return '';
        }

        $regular = (float) preg_replace('/[^0-9.]/', '', $regular_price);
        $sale    = (float) preg_replace('/[^0-9.]/', '', $sale_price);
        if ($regular <= 0 || $sale < 0 || $sale >= $regular) {
            return '';
        }

        return (string) round((($regular - $sale) / $regular) * 100) . '%';
    }
}

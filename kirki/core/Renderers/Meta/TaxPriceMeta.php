<?php

/** Tax price renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Reads kirki_ecommerce_cart (a CartResource array). Tax shows once the cart has tax lines;
 * without them (no address yet) the element keeps its designed text, e.g. "-".
 */
class TaxPriceMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $pricing = $options['kirki_ecommerce_cart']['pricing'] ?? [];
        if (empty($pricing['tax_lines'])) {
            return null;
        }

        $price = $pricing['display_tax_total_money_object']['display'] ?? null;

        return null !== $price ? (string) $price : null;
    }
}

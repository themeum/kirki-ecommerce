<?php

/** Product brand title renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class BrandTitleMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        // 1. Brand item from the current render context (filter item or collection item).
        $brand = static::resolve_item($options, 'kirki_ecommerce_brand', 'ecom_filter_option');
        $name  = static::get_name_from($brand);
        if (null !== $name) {
            return $name;
        }

        // 2. Product's brand (when inside a product card / item).
        $product = $this->product($options);
        if (!empty($product['brand_title'])) {
            return (string) $product['brand_title'];
        }

        // Product brand may be a plain string or a name-keyed array/object.
        $brand_field = $product['brand'] ?? null;
        $name        = is_string($brand_field) ? $brand_field : static::get_name_from($brand_field);

        return $name;
    }
}

<?php

/** Color / list variant selector instance: renders the product attributes of its type. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * The template is one selector, filled from kirki_ecommerce_attribute (VariantItem). Inside a
 * variants group (VariantsItems) the attribute is given. Placed on its own inside a product
 * (e.g. a product card), the template renders once per product attribute of its type:
 * variant-color for color attributes, variant-list for the others.
 */
class VariantInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (!empty($options['kirki_ecommerce_attribute']) || empty($product) || !is_array($product)) {
            return parent::asset_html($options);
        }

        $html = '';
        foreach ($product['attributes'] ?? [] as $attribute) {
            if (!empty($attribute['values']) && static::type_for($attribute) === ($this->element['properties']['assetId'] ?? '')) {
                $options['kirki_ecommerce_attribute'] = $attribute;
                $html                                .= parent::asset_html($options);
            }
        }

        return $html;
    }

    /** The variant asset that renders this product attribute. */
    public static function type_for(array $attribute): string
    {
        return 'color' === ($attribute['type'] ?? '') ? 'variant-color' : 'variant-list';
    }
}

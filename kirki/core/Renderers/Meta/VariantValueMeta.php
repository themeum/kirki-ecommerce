<?php

/** Product attribute values: kirki-ecom-meta with type "variant-value" or "variant-selected-value". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Item\VariantItem;
use Kirki\EcommerceElements\Renderers\Item\VariantValueItem;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * variant-value: the value of the option it sits in (VariantValueItem).
 * variant-selected-value: the attribute's selected value, updated by scripts/ProductDetails/variants.js.
 */
class VariantValueMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $current_label = $options['kirki_ecommerce_variant_settings']['currentVariantLabel'] ?? true;
        if ('variant-selected-value' === $this->type && !$current_label) {
            return '';
        }
        if ('variant-value' === $this->type && empty($options['kirki_ecommerce_variant_name'])) {
            return '';
        }

        return parent::render($props);
    }

    protected function value(array $options): ?string
    {
        if ('variant-value' === $this->type) {
            $value = $options[VariantValueItem::VALUE] ?? [];
        } else {
            $attribute = $options['kirki_ecommerce_attribute'] ?? null;
            $value     = is_array($attribute) ? VariantItem::selected_value($attribute) : [];
        }

        return isset($value['value']) ? (string) $value['value'] : null;
    }
}

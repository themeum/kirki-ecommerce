<?php

/** Product ribbon instance: renders the normal and out-of-stock states. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

class ProductRibbonInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (!is_array($product) || empty($product)) {
            return parent::asset_html($options);
        }

        $out_of_stock = !empty($product['variants']) && !$this->has_stock($product['variants']);
        if (!$out_of_stock && empty($product['ribbon'])) {
            return '';
        }

        $active = $out_of_stock ? 'out-of-stock' : 'default';
        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'product-ribon',
                'data-ecom-state-value' => $state,
                'data-element_hide'     => $state === $active ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }

    /** Match the provider's one-unit stock check for each variant. */
    protected function has_stock(array $variants): bool
    {
        foreach ($variants as $variant) {
            if (!is_array($variant)) {
                continue;
            }
            if (!empty($variant['track_inventory'])) {
                if (!empty($variant['allow_back_order']) || (int) ($variant['available_quantity'] ?? 0) >= 1) {
                    return true;
                }
            } elseif (!empty($variant['in_stock'])) {
                return true;
            }
        }

        return false;
    }
}

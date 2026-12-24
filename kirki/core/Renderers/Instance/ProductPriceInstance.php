<?php

/** Product price instance: renders regular and sale states for a product. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use Kirki\EcommerceElements\Renderers\Meta\SalePriceMeta;

defined('ABSPATH') || exit;

class ProductPriceInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (empty($product) || !is_array($product)) {
            return parent::asset_html($options);
        }

        $active     = !empty(SalePriceMeta::sale_price($product)) ? 'sale' : 'regular';
        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'product-price',
                'data-ecom-state-value' => $state,
                'data-element_hide'     => $state === $active ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

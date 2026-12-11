<?php

/** Add to cart instance: renders every state of the button for a product. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * Inside a product every template state renders. The state matching the selected variant's
 * stock is shown, so scripts/ProductDetails/addToCart.js can switch it when the variant changes.
 */
class AddToCartInstance extends EcomInstance
{
    protected const IN_STOCK     = 'in-stock';
    protected const OUT_OF_STOCK = 'out-of-stock';

    protected const AVAILABLE = ['in_stock', 'low_stock'];

    protected function asset_html(array $options): string
    {
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (empty($product) || !is_array($product)) {
            return parent::asset_html($options);
        }

        $status     = $product['selected_variant_status'] ?? $product['availability_status'] ?? '';
        $active     = in_array($status, static::AVAILABLE, true) ? static::IN_STOCK : static::OUT_OF_STOCK;
        $variant_id = (string) (int) ($product['selected_variant_id'] ?? 0);
        $attributes = [];

        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'          => 'add-to-cart',
                'data-ecom-state-value'    => $state,
                'data-selected-variant-id' => $variant_id,
                'data-element_hide'        => $state === $active ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

<?php

/** View cart instance: the default state for an empty cart, the added state (with the count) otherwise. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Resource\CartResource;
use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/** Both states are on the page: scripts/viewCart/viewCart.js switches them when the cart changes. */
class ViewCartInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        $cart = $options['kirki_ecommerce_cart'] ?? CartResource::current();
        if (!is_array($cart)) {
            return parent::asset_html($options);
        }

        $options['kirki_ecommerce_cart'] = $cart;
        if (!empty($options['assetState'])) {
            return parent::asset_html($options);
        }

        $count      = $cart['items_count'] ?? count($cart['items'] ?? []);
        $has_items  = (int) $count > 0;
        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'view-cart',
                'data-ecom-state-value' => $state,
                'data-element_hide'     => ('default' === $state) === $has_items ? 'true' : null,
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

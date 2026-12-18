<?php

/** View cart instance: shows the count state when the cart has items. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Resource\CartResource;
use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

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
        $active     = (int) $count > 0 ? 'icon' : 'default';
        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'view-cart',
                'data-ecom-state-value' => $state,
                'data-element_hide'     => $state === $active ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

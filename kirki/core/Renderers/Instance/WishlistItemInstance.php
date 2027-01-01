<?php

/** Wishlist item instance: one wishlisted product, in its default or removing state. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * The wishlist-item asset has the states default and removing.
 *
 * With a product (an item of the mini wishlist's collection) every state renders, all hidden except
 * default. Each copy's root gets data-ecom-state="wishlist-item", data-ecom-state-value and
 * data-ecom-wishlist-line (the product id), so scripts/addToWishlist/addToWishlist.js can switch the
 * item to removing when its remove-from-wishlist button is clicked, and back on undo.
 */
class WishlistItemInstance extends EcomInstance
{
    protected const DEFAULT = 'default';

    protected function asset_html(array $options): string
    {
        $product_id = (int) ($options['kirki_ecommerce_product']['id'] ?? 0);
        if (!$product_id || !$this->asset_states()) {
            return parent::asset_html($options);
        }

        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'         => 'wishlist-item',
                'data-ecom-state-value'   => $state,
                'data-ecom-wishlist-line' => (string) $product_id,
                'data-element_hide'       => static::DEFAULT === $state ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

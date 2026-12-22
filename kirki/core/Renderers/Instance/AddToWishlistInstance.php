<?php

/** Add to wishlist instance: shows remove-from-wishlist when the product is already wishlisted. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Resource\WishlistResource;
use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/** Renders each accepted add-to-wishlist state, showing the one matching the current wishlist. */
class AddToWishlistInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {

        if (in_array($options['assetState'] ?? '', $this->asset_states(), true)) {
            return parent::asset_html($options);
        }

        $variant_id = (int) ($options['kirki_ecommerce_product']['default_variant_id'] ?? 0);
        $wishlisted_ids = WishlistResource::variant_ids();
        $wishlisted = $variant_id && in_array($variant_id, $wishlisted_ids, true);
        $active     = $wishlisted ? 'remove-from-wishlist' : 'add-to-wishlist';

        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'add-to-wishlist',
                'data-ecom-state-value' => $state,
                'data-element_hide'     => $state === $active ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}

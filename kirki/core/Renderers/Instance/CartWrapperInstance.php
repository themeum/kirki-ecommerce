<?php

/** Cart wrapper instance: the cart in its added or empty state, plus a hidden loading state. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Resource\CartResource;
use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The cart-wrapper asset has the states added, empty and loading, each a kirki-ecom-wrapper of
 * type cart-wrapper (CartWrapper). The instance loads the visitor's cart into kirki_ecommerce_cart
 * and renders "empty" when it has no lines, else "added". The loading state renders hidden next to
 * it, and the instance root gets kirki-ecom-instance="cart-wrapper", so scripts/cart/cartWrapper.js
 * can show loading while it renders the instance again after the cart changed.
 */
class CartWrapperInstance extends EcomInstance
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        if (!isset($options['kirki_ecommerce_cart'])) {
            $cart = CartResource::current('', true);
            if (null !== $cart) {
                $options['kirki_ecommerce_cart'] = $cart;
            }
        }
        $props['options'] = $options;

        $tags = new WP_HTML_Tag_Processor(parent::render($props));
        if ($tags->next_tag()) {
            $tags->set_attribute('kirki-ecom-instance', 'cart-wrapper');
        }

        return $tags->get_updated_html();
    }

    protected function asset_html(array $options): string
    {
        // No cart (cart module off), or a state chosen above it: render as asked.
        if (!isset($options['kirki_ecommerce_cart']) || !empty($options['assetState'])) {
            return parent::asset_html($options);
        }

        $active = empty($options['kirki_ecommerce_cart']['items']) ? 'empty' : 'added';

        return $this->render_states(
            $options,
            [
                $active   => [
                    'data-ecom-state'       => 'cart-wrapper',
                    'data-ecom-state-value' => $active,
                ],
                // 'loading' => array(
                //  'data-ecom-state'       => 'cart-wrapper',
                //  'data-ecom-state-value' => 'loading',
                //  'data-element_hide'     => 'true',
                // ),
            ]
        );
    }
}

<?php

/** Remove from cart: kirki-ecom-action with type "remove-from-cart", handled by scripts/cart/cartLines.js. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

defined('ABSPATH') || exit;

class RemoveFromCartAction extends EcomAction
{
    public function render(array $props): string
    {
        $settings = $props['options']['kirki_ecommerce_cart_item_settings'] ?? [];

        if (false === ($settings['removeButton'] ?? true)) {
            return '';
        }

        return parent::render($props);
    }
}

<?php

/** Cart item instance: one cart line per cart item, in its default, out-of-stock or removing state. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use Kirki\EcommerceElements\Renderers\Item\CartItem;

defined('ABSPATH') || exit;

/**
 * The cart-item asset has the states default, out-of-stock and removing, each a kirki-ecom-item of
 * type cart. Without a cart (the editor, the hidden footer copy) it renders as designed.
 *
 * With a cart, every line renders one copy per state, all hidden except its active one
 * (out-of-stock when the line can not be ordered, else default). Each copy's root gets
 * data-ecom-state="cart-item", data-ecom-state-value and data-ecom-cart-line (the cart item id), so
 * scripts/cart/cartLines.js can switch a line to removing and back on undo.
 */
class CartItemInstance extends EcomInstance
{
    protected const DEFAULT      = 'default';
    protected const OUT_OF_STOCK = 'out-of-stock';

    protected function asset_html(array $options): string
    {
        if (!isset($options['kirki_ecommerce_cart'])) {
            return parent::asset_html($options);
        }

        $html = '';
        foreach (CartItem::line_options($options) as $line_options) {
            $html .= $this->render_states($line_options, $this->line_states($line_options['kirki_ecommerce_cart_item']));
        }

        return $html;
    }

    /** Every state of the line, all hidden except its active one. */
    protected function line_states(array $line): array
    {
        $line_id   = (string) ($line['id'] ?? '');
        $orderable = '' === QuantityStepperInstance::unavailable_message($line['product'] ?? []);
        $active    = $orderable ? static::DEFAULT : static::OUT_OF_STOCK;

        $attributes = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'       => 'cart-item',
                'data-ecom-state-value' => $state,
                'data-ecom-cart-line'   => $line_id,
                'data-element_hide'     => $state === $active ? null : 'true',
            ];
        }

        return $attributes;
    }
}

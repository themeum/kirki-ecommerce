<?php
/** Cart item instance: one cart line per cart item, in its default, out-of-stock or removing state. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use Kirki\EcommerceElements\Renderers\Item\CartItem;
use Kirki\EcommerceElements\Renderers\Wrapper\CartWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cart-item asset has the states default, out-of-stock and removing, each a kirki-ecom-item of
 * type cart. Without a cart (the editor, the hidden footer copy) it renders as designed.
 *
 * With a cart, every line renders one copy per state, all hidden except its active one
 * (out-of-stock when the line can not be ordered, else default). Each copy's root gets
 * data-ecom-state="cart-item", data-ecom-state-value and data-ecom-cart-line (the cart item id), so
 * scripts/cart/cartLines.js can switch a line to removing and back on undo.
 */
class CartItemInstance extends EcomInstance {
	private const DEFAULT      = 'default';
	private const OUT_OF_STOCK = 'out-of-stock';

	protected function asset_html( array $options ): string {
		if ( ! isset( $options['kirki_ecommerce_cart'] ) ) {
			return parent::asset_html( $options );
		}

		$lines = array_values( $options['kirki_ecommerce_cart']['items'] ?? array() );
		$limit = CartWrapper::line_limit( $options );
		if ( null !== $limit ) {
			$lines = array_slice( $lines, 0, $limit );
		}

		$html = '';
		foreach ( $lines as $line ) {
			$line_options                              = $options;
			$line_options['kirki_ecommerce_cart_item'] = $line;
			$line_options['kirki_ecommerce_product']   = $line['product'] ?? array();
			$line_options[ CartItem::IN_LINE ]         = true;

			$html .= $this->render_states( $line_options, $this->line_states( $line ) );
		}

		return $html;
	}

	/** Every state of the line, all hidden except its active one. */
	private function line_states( array $line ): array {
		$line_id   = (string) ( $line['id'] ?? '' );
		$orderable = '' === QuantityStepperInstance::unavailable_message( $line['product'] ?? array() );
		$active    = $orderable ? self::DEFAULT : self::OUT_OF_STOCK;

		$attributes = array();
		foreach ( $this->asset_states() as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'       => 'cart-item',
				'data-ecom-state-value' => $state,
				'data-ecom-cart-line'   => $line_id,
				'data-element_hide'     => $state === $active ? null : 'true',
			);
		}

		return $attributes;
	}
}
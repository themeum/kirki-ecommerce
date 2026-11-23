<?php
/** Add to cart instance: renders every state of the button for a product. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inside a product both states render, the one not matching the selected variant's stock hidden,
 * so scripts/ProductDetails/addToCart.js can switch them when the variant changes.
 */
class AddToCartInstance extends EcomInstance {
	private const STATES = array( 'in-stock', 'out-of-stock', 'loading', 'success', 'error' );

	private const IN_STOCK     = 'in-stock';
	private const OUT_OF_STOCK = 'out-of-stock';

	private const AVAILABLE = array( 'in_stock', 'low_stock' );

	protected function asset_html( array $options ): string {
		$product = $options['kirki_ecommerce_product'] ?? null;
		if ( empty( $product ) || ! is_array( $product ) ) {
			return parent::asset_html( $options );
		}

		$status     = $product['selected_variant_status'] ?? $product['availability_status'] ?? '';
		$active     = in_array( $status, self::AVAILABLE, true ) ? self::IN_STOCK : self::OUT_OF_STOCK;
		$variant_id = (string) (int) ( $product['selected_variant_id'] ?? 0 );
		$attributes = array();

		foreach ( self::STATES as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'          => 'add-to-cart',
				'data-ecom-state-value'    => $state,
				'data-selected-variant-id' => $variant_id,
				'data-element_hide'        => $state === $active ? null : 'true',
			);
		}

		return $this->render_states( $options, $attributes );
	}
}
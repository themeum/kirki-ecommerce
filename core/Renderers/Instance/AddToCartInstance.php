<?php
/** Add to cart instance: renders the in-stock and out-of-stock states for a product. */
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
	protected function asset_html( array $options ): string {
		$product = $options['kirki_ecommerce_product'] ?? null;
		if ( empty( $product ) || ! is_array( $product ) ) {
			return parent::asset_html( $options );
		}

		$status     = $product['selected_variant_status'] ?? $product['availability_status'] ?? '';
		$active     = in_array( $status, array( 'in_stock', 'low_stock' ), true ) ? 'in-stock' : 'out-of-stock';
		$attributes = array();
		foreach ( array( 'in-stock', 'out-of-stock' ) as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'          => 'add-to-cart',
				'data-ecom-state-value'    => $state,
				'data-selected-variant-id' => (string) (int) ( $product['selected_variant_id'] ?? 0 ),
				'data-element_hide'        => $state === $active ? null : 'true',
			);
		}

		return $this->render_states( $options, $attributes );
	}
}

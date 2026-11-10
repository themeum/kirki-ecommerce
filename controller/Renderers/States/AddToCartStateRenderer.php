<?php
/** Renders the stock states of an accepted Add to cart asset. */
namespace Kirki\EcommerceElements\Renderers\States;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AddToCartStateRenderer {
	public static function supports( array $reference, array $template, array $options ): bool {
		return 'add-to-cart' === ( $reference['assetId'] ?? '' )
			&& 'states' === ( $template['blocks'][ $template['root'] ]['name'] ?? '' )
			&& ! empty( $options['kirki_ecommerce_product'] );
	}

	/**
	 * @param array    $options      Product render context.
	 * @param callable $render_state Renders the accepted template with a chosen assetState.
	 */
	public function render( array $options, callable $render_state ): string {
		$product    = $options['kirki_ecommerce_product'];
		$status     = $product['selected_variant_status'] ?? $product['availability_status'] ?? '';
		$active     = in_array( $status, array( 'in_stock', 'low_stock' ), true ) ? 'in-stock' : 'out-of-stock';
		$variants   = esc_attr( wp_json_encode( $product['variants'] ?? array() ) );
		$variant_id = (int) ( $product['selected_variant_id'] ?? 0 );
		$html       = '<div data-ecom-add-to-cart data-product-variants="' . $variants . '" data-selected-variant-id="' . $variant_id . '">';

		foreach ( array( 'in-stock', 'out-of-stock' ) as $state ) {
			$options['assetState'] = $state;
			$hidden = $state === $active ? '' : ' style="display:none"';
			$html  .= '<div data-ecom-stock-state="' . esc_attr( $state ) . '"' . $hidden . '>';
			$html  .= $render_state( $options );
			$html  .= '</div>';
		}

		return $html . '</div>';
	}
}

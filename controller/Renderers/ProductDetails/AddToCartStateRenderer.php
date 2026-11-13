<?php
/** Renders the stock states of an accepted Add to cart asset. */
namespace Kirki\EcommerceElements\Renderers\ProductDetails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AddToCartStateRenderer {
	public static function can_render( array $reference, array $template, array $options ): bool {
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
		$variant_id = (int) ( $product['selected_variant_id'] ?? 0 );
		$html       = '';

		foreach ( array( 'in-stock', 'out-of-stock' ) as $state ) {
			$options['assetState'] = $state;
			$attributes = array(
				'data-ecom-state'           => 'add-to-cart',
				'data-ecom-state-value'     => $state,
				'data-selected-variant-id' => (string) $variant_id,
			);
			if ( $state !== $active ) {
				$attributes['data-element_hide'] = 'true';
			}
			$html .= StateMarkup::add_attributes( $render_state( $options ), $attributes );
		}

		return $html;
	}
}

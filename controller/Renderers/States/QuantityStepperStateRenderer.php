<?php
/** Renders both states of an accepted Quantity stepper asset. */
namespace Kirki\EcommerceElements\Renderers\States;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuantityStepperStateRenderer {
	public static function supports( array $reference, array $template, array $options ): bool {
		return 'quantity-stepper' === ( $reference['assetId'] ?? '' )
			&& 'states' === ( $template['blocks'][ $template['root'] ]['name'] ?? '' )
			&& ! empty( $options['kirki_ecommerce_product'] );
	}

	/**
	 * @param array    $options      Product render context.
	 * @param callable $render_state Renders the accepted template with a chosen assetState.
	 */
	public function render( array $options, callable $render_state ): string {
		$product    = $options['kirki_ecommerce_product'];
		$variants   = esc_attr( wp_json_encode( $product['variants'] ?? array() ) );
		$variant_id = (int) ( $product['selected_variant_id'] ?? 0 );
		$html       = '<div data-ecom-quantity-stepper data-product-variants="' . $variants . '" data-selected-variant-id="' . $variant_id . '" data-quantity="1">';

		foreach ( array( 'default', 'information' ) as $state ) {
			$options['assetState'] = $state;
			$hidden = 'default' === $state ? '' : ' style="display:none"';
			$html  .= '<div data-ecom-quantity-state="' . esc_attr( $state ) . '"' . $hidden . '>';
			$html  .= $render_state( $options );
			$html  .= '</div>';
		}

		return $html . '</div>';
	}
}

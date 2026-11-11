<?php
/** Renders both states of an accepted Quantity stepper asset. */
namespace Kirki\EcommerceElements\Renderers\ProductDetails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuantityStepperStateRenderer {
	public static function can_render( array $reference, array $template, array $options ): bool {
		return 'quantity-stepper' === ( $reference['assetId'] ?? '' )
			&& 'states' === ( $template['blocks'][ $template['root'] ]['name'] ?? '' )
			&& ! empty( $options['kirki_ecommerce_product'] );
	}

	/**
	 * @param array    $options      Product render context.
	 * @param callable $render_state Renders the accepted template with a chosen assetState.
	 */
	public function render( array $options, callable $render_state ): string {
		$product     = $options['kirki_ecommerce_product'];
		$variant_id  = (int) ( $product['selected_variant_id'] ?? 0 );
		$instance_id = wp_unique_id( 'ecom-quantity-' );
		$html        = '';

		foreach ( array( 'default', 'information' ) as $state ) {
			$options['assetState'] = $state;
			$attributes = array(
				'data-ecom-state'           => 'quantity-stepper',
				'data-ecom-state-value'     => $state,
				'data-ecom-instance-id'    => $instance_id,
				'data-selected-variant-id' => (string) $variant_id,
				'data-quantity'             => '1',
			);
			if ( 'default' !== $state ) {
				$attributes['data-element_hide'] = 'true';
			}
			$html .= StateMarkup::add_attributes( $render_state( $options ), $attributes );
		}

		return $html;
	}
}

<?php
/** Quantity stepper instance: renders the default and information states for a product. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inside a product both states render, information hidden, sharing data-ecom-instance-id so
 * scripts/ProductDetails/quantityStepper.js keeps them in sync and shows information when the
 * quantity passes the stock.
 */
class QuantityStepperInstance extends EcomInstance {
	protected function asset_html( array $options ): string {
		$product = $options['kirki_ecommerce_product'] ?? null;
		if ( empty( $product ) || ! is_array( $product ) ) {
			return parent::asset_html( $options );
		}

		$instance_id = wp_unique_id( 'ecom-quantity-' );
		$attributes  = array();
		foreach ( array( 'default', 'information' ) as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'          => 'quantity-stepper',
				'data-ecom-state-value'    => $state,
				'data-ecom-instance-id'    => $instance_id,
				'data-selected-variant-id' => (string) (int) ( $product['selected_variant_id'] ?? 0 ),
				'data-quantity'            => '1',
				'data-element_hide'        => 'default' === $state ? null : 'true',
			);
		}

		return $this->render_states( $options, $attributes );
	}
}

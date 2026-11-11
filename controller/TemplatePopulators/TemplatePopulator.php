<?php
/** Routes accepted asset templates to their context-specific populator. */
namespace Kirki\EcommerceElements\TemplatePopulators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TemplatePopulator {
	/** Render an asset after applying the current collection item's data. */
	public function render( array $reference, array $template, array $options, callable $render_template ): string {
		if ( ! empty( $options['kirki_ecommerce_product'] ) || ! empty( $options['kirki_ecommerce_attribute'] ) ) {
			return ( new ProductDetailsTemplatePopulator() )->render( $reference, $template, $options, $render_template );
		}

		return $render_template( $template, $options );
	}
}

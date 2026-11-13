<?php
/** Routes accepted asset templates to their context-specific populator. */
namespace Kirki\EcommerceElements\TemplatePopulators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TemplatePopulator {
	/** Whether this asset needs product-specific template handling. */
	public static function handles_product_asset( array $reference, array $options ): bool {
		$asset_id = (string) ( $reference['assetId'] ?? '' );
		if ( in_array( $asset_id, array( 'variant-color', 'variant-list' ), true ) ) {
			return is_array( $options['kirki_ecommerce_attribute'] ?? null );
		}

		return in_array( $asset_id, array( 'add-to-cart', 'quantity-stepper', 'product-gallery' ), true )
			&& ! empty( $options['kirki_ecommerce_product'] );
	}

	/** Render an asset after applying the current collection item's data. */
	public function render( array $reference, array $template, array $options, callable $render_template ): string {
		return ( new ProductDetailsTemplatePopulator() )->render( $reference, $template, $options, $render_template );
	}
}

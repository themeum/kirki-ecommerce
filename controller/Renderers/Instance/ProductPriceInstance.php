<?php
/** Product price instance: renders regular and sale states for a product. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use Kirki\EcommerceElements\Renderers\Meta\SalePriceMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductPriceInstance extends EcomInstance {
	protected function asset_html( array $options ): string {
		$product = $options['kirki_ecommerce_product'] ?? null;
		if ( empty( $product ) || ! is_array( $product ) ) {
			return parent::asset_html( $options );
		}

		$active     = self::state( $product );
		$attributes = array();
		foreach ( array( 'regular', 'sale' ) as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'       => 'product-price',
				'data-ecom-state-value' => $state,
				'data-element_hide'     => $state === $active ? null : 'true',
			);
		}

		return $this->render_states( $options, $attributes );
	}

	/** State of the price asset for a product: 'sale' while it has a sale price, else 'regular'. */
	public static function state( array $product ): string {
		return ! empty( SalePriceMeta::sale_price( $product ) ) ? 'sale' : 'regular';
	}

	/**
	 * Builder preview inside a product collection item shows the same state as the frontend
	 * (kirki_library_asset_preview_options).
	 */
	public static function preview_options( $options, $asset ) {
		$product = $options['kirki_ecommerce_product'] ?? null;
		if ( 'product-price' === ( $asset['asset_id'] ?? '' ) && is_array( $product ) && '' === ( $options['assetState'] ?? '' ) ) {
			$options['assetState'] = self::state( $product );
		}

		return $options;
	}
}

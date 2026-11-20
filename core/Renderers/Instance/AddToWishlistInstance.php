<?php
/** Add to wishlist instance: shows remove-from-wishlist when the product is already wishlisted. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\GlobalAssets\ShopperData;
use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The add-to-wishlist asset has the states add-to-wishlist, remove-from-wishlist and loading. */
class AddToWishlistInstance extends EcomInstance {
	private const STATES = array( 'add-to-wishlist', 'remove-from-wishlist' );

	protected function asset_html( array $options ): string {

		if ( ! empty( $options['assetState'] ) ) {
			return parent::asset_html( $options );
		}

		$variant_id = (int) ( $options['kirki_ecommerce_product']['default_variant_id'] ?? 0 );
		$wishlisted_ids = ShopperData::wishlisted_variant_ids();
		$wishlisted = $variant_id && in_array( $variant_id, $wishlisted_ids, true );
		$active     = $wishlisted ? 'remove-from-wishlist' : 'add-to-wishlist';

		$attributes = array();
		foreach ( self::STATES as $state ) {
			$attributes[ $state ] = array(
				'data-ecom-state'       => 'add-to-wishlist',
				'data-ecom-state-value' => $state,
				'data-element_hide'     => $state === $active ? null : 'true',
			);
		}

		return $this->render_states( $options, $attributes );
	}
}
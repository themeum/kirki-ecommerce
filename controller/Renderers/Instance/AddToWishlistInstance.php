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
	protected function asset_html( array $options ): string {
		if ( empty( $options['assetState'] ) ) {
			$variant_id = (int) ( $options['kirki_ecommerce_product']['default_variant_id'] ?? 0 );
			if ( $variant_id && in_array( $variant_id, ShopperData::wishlisted_variant_ids(), true ) ) {
				$options['assetState'] = 'remove-from-wishlist';
			}
		}

		return parent::asset_html( $options );
	}
}

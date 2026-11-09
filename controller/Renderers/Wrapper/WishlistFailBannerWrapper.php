<?php
/** Wishlist failure banner wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WishlistFailBannerWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'wishlist-fail-banner';
	}
}

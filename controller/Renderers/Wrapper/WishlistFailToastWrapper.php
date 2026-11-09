<?php
/** Wishlist failure toast wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WishlistFailToastWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'wishlist-fail-toast';
	}
}

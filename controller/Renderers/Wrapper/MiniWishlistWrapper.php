<?php
/** Mini wishlist wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MiniWishlistWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'mini-wishlist';
	}
}

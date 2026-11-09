<?php
/** Cart success banner wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CartSuccessBannerWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'cart-success-banner';
	}
}

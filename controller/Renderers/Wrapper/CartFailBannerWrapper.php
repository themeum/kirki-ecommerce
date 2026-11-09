<?php
/** Cart failure banner wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CartFailBannerWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'cart-fail-banner';
	}
}

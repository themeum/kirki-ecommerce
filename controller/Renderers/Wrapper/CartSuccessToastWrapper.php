<?php
/** Cart success toast wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CartSuccessToastWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'cart-success-toast';
	}
}

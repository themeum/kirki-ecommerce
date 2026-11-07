<?php
/** Floating cart wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FloatingCartWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'floating-cart';
	}
}

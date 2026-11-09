<?php
/** Login prompt overlay wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LoginPromptOverlayWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'login-prompt-overlay';
	}
}

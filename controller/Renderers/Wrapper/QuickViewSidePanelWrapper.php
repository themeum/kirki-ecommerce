<?php
/** Quick-view side panel wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuickViewSidePanelWrapper extends EcomWrapper {
	protected function asset_id(): string {
		return 'quick-view-side-panel';
	}
}

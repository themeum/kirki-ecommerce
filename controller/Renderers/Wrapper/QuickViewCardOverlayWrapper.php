<?php
/** Quick-view card overlay wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuickViewCardOverlayWrapper extends EcomWrapper {

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$tags->set_attribute( 'data-ecom-wrapper-type', 'popup' );
	}

	protected function asset_id(): string {
		return 'quick-view-card-overlay';
	}
}

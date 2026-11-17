<?php
/** Quick-view bottom drawer wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuickViewBottomDrawerWrapper extends EcomWrapper {

	// Temporary: 'toast' positions it in a bottom corner until the bottom drawer gets its own type.
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$tags->set_attribute( 'data-ecom-wrapper-type', 'bottom-center' );
	}

	protected function asset_id(): string {
		return 'quick-view-bottom-drawer';
	}
}
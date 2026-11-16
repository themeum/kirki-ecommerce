<?php
/** Quick-view side panel wrapper renderer. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuickViewSidePanelWrapper extends EcomWrapper {

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$tags->set_attribute( 'data-ecom-wrapper-type', 'side-panel' );
	}

	protected function asset_id(): string {
		return 'quick-view-side-panel';
	}
}

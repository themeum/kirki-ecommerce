<?php
/** Apply button of a filter panel: kirki-ecom-action with type "filter-apply". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * properties.settings.applyOn (right panel "Show on"): from which viewport the button shows and its filter
 * panels wait for it, as data-apply-on for Ecommerce/src/preview/scripts/filter/panel.js. A viewport id,
 * 'md' for every device, '' never.
 */
class FilterApplyAction extends EcomAction {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$tags->set_attribute( 'data-apply-on', sanitize_key( (string) ( $this->element['properties']['settings']['applyOn'] ?? '' ) ) );
	}
}

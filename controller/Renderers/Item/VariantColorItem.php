<?php
/** Color variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantColorItem extends EcomItem {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$state = (string) ( $this->element['properties']['settings']['state'] ?? '' );

		if ( in_array( $state, array( 'default', 'active', 'disabled' ), true ) ) {
			$tags->set_attribute( 'data-variant-state', $state );
		}
	}
}

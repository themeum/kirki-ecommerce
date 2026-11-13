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
		$settings = $this->element['properties']['settings'] ?? array();
		$state    = (string) ( $settings['state'] ?? '' );

		if ( in_array( $state, array( 'default', 'active', 'disabled' ), true ) ) {
			$tags->set_attribute( 'data-variant-state', $state );
		}
		if ( ! empty( $settings['valueId'] ) ) {
			$tags->set_attribute( 'data-variant-value-id', (string) (int) $settings['valueId'] );
		}
		$color = sanitize_hex_color( (string) ( $settings['color'] ?? '' ) );
		if ( $color ) {
			$style = 'background-color:' . $color . ';border-color:' . $color . ';';
			if ( 'active' !== $state ) {
				$style .= 'box-shadow:none;';
			}
			$tags->set_attribute( 'style', $style );
		}
	}
}

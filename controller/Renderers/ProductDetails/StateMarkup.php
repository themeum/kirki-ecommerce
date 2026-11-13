<?php
/** Adds product state attributes to an accepted asset's rendered root. */
namespace Kirki\EcommerceElements\Renderers\ProductDetails;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StateMarkup {
	/** The rendered template may start with style tags, so find its first element. */
	public static function add_attributes( string $html, array $attributes ): string {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( 'style' === strtolower( $tags->get_tag() ) ) {
				continue;
			}

			foreach ( $attributes as $name => $value ) {
				$tags->set_attribute( $name, $value );
			}
			return $tags->get_updated_html();
		}

		return $html;
	}
}

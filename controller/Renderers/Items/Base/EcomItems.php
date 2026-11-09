<?php
/** Base renderer of kirki-ecom-items elements. */
namespace Kirki\EcommerceElements\Renderers\Items\Base;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EcomItems {
	protected $element;
	protected $type;

	public function __construct( array $element ) {
		$this->element = $element;
		$this->type    = (string) ( $element['properties']['type'] ?? '' );
	}

	public function render( array $props ): string {
		$options = $props['options'] ?? array();
		$html    = (string) call_user_func( $props['generate_element'], $this->element, $options );
		$tags    = new WP_HTML_Tag_Processor( $html );

		if ( ! $tags->next_tag() ) {
			return $html;
		}

		$tags->set_attribute( 'kirki-ecom-items', $this->type );

		return $tags->get_updated_html();
	}
}

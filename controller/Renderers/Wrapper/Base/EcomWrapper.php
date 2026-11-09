<?php
/** Base renderer of kirki-ecom-wrapper elements. */
namespace Kirki\EcommerceElements\Renderers\Wrapper\Base;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EcomWrapper {
	protected $element;

	public function __construct( array $element ) {
		$this->element = $element;
	}

	public function render( array $props ): string {
		$options = $props['options'] ?? array();
		$html    = (string) call_user_func( $props['generate_element'], $this->element, $options );
		$tags    = new WP_HTML_Tag_Processor( $html );

		if ( ! $tags->next_tag() ) {
			return $html;
		}

		$tags->set_attribute( 'kirki-ecom-wrapper', $this->asset_id() );

		return $tags->get_updated_html();
	}

	protected function asset_id(): string {
		return (string) ( $this->element['properties']['assetId'] ?? '' );
	}
}

<?php
/** Base renderer of kirki-ecom-meta elements. */
namespace Kirki\EcommerceElements\Renderers\Meta\Base;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EcomMeta {
	protected $element;
	protected $type;

	public function __construct( array $element ) {
		$this->element = $element;
		$this->type    = (string) ( $element['properties']['type'] ?? '' );
	}

	public function render( array $props ): string {
		$options = $props['options'] ?? array();
		$element = $this->element;
		$value   = $this->value( $options );

		if ( null !== $value ) {
			$element['properties']['contents'] = array( $value );
		}
		if ( empty( $element['children'] ) && isset( $element['properties']['contents'] ) ) {
			unset( $element['children'] );
		}

		$html = (string) call_user_func( $props['generate_element'], $element, $options );
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag() ) {
			return $html;
		}

		$tags->set_attribute( 'kirki-ecom-meta', $this->type );

		return $tags->get_updated_html();
	}

	protected function value( array $options ): ?string {
		return null;
	}

	protected function product( array $options ): array {
		$product = $options['kirki_ecommerce_product'] ?? array();

		return is_array( $product ) ? $product : array();
	}
}

<?php
/** One value of a product attribute: base of the variant-color and variant-list items. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Without an attribute the item renders as designed, its state, value id and color taken from
 * properties.settings.
 *
 * With kirki_ecommerce_attribute (VariantItem), the first value item is the design of an option:
 * it renders once per attribute value, the selected value active, and the sample items after it
 * are left out. Each passes its value as VALUE to the variant-value meta inside.
 */
class VariantValueItem extends EcomItem {
	/** Render option: the attribute value of the option being rendered. */
	public const VALUE = 'ecom_variant_value';

	public function render( array $props ): string {
		$options   = $props['options'] ?? array();
		$attribute = $options['kirki_ecommerce_attribute'] ?? null;
		if ( empty( $attribute['values'] ) || isset( $options[ self::VALUE ] ) ) {
			return parent::render( $props );
		}

		if ( ! $this->is_first_of_type( $props ) ) {
			return '';
		}

		$html = '';
		foreach ( $attribute['values'] as $value ) {
			$props['options']                = $options;
			$props['options'][ self::VALUE ] = $value;
			$html                           .= parent::render( $props );
		}

		return $html;
	}

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$settings = $this->element['properties']['settings'] ?? array();
		$state    = (string) ( $settings['state'] ?? '' );
		$value_id = (int) ( $settings['valueId'] ?? 0 );
		$color    = (string) ( $settings['color'] ?? '' );

		$value = $options[ self::VALUE ] ?? null;
		if ( is_array( $value ) ) {
			$selected = VariantItem::selected_value( $options['kirki_ecommerce_attribute'] );
			$value_id = (int) ( $value['id'] ?? 0 );
			$state    = (int) ( $selected['id'] ?? 0 ) === $value_id ? 'active' : 'default';
			$color    = (string) ( $value['color'] ?? '' );
			$tags->set_attribute( 'aria-label', (string) ( $value['value'] ?? '' ) );
			$tags->set_attribute( 'aria-pressed', 'active' === $state ? 'true' : 'false' );
		}

		if ( in_array( $state, array( 'default', 'active', 'disabled' ), true ) ) {
			$tags->set_attribute( 'data-variant-state', $state );
		}
		if ( $value_id > 0 ) {
			$tags->set_attribute( 'data-variant-value-id', (string) $value_id );
		}

		$style = $this->style( $state, $value_id, sanitize_hex_color( $color ) ?: '' );
		if ( '' !== $style ) {
			$tags->set_attribute( 'style', $style );
		}
	}

	/** Inline style of the option; '' for none. */
	protected function style( string $state, int $value_id, string $color ): string {
		return '';
	}
}

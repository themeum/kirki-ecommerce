<?php
/** Product variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One product attribute (Color, Size, ...). Inside a variant asset it gets the attribute from
 * kirki_ecommerce_attribute (VariantsItems); wrapping a variant asset on a page, it picks the
 * product attribute matching the asset and its position.
 *
 * data-attribute-id marks the selector for scripts/ProductDetails/variants.js. The elements
 * inside read the attribute: variant-name and variant-selected-value metas, and the
 * variant-color / variant-list items (VariantValueItem) repeated once per value.
 */
class VariantItem extends EcomItem {
	public function render( array $props ): string {
		$options = $props['options'] ?? array();
		if ( empty( $options['kirki_ecommerce_attribute'] ) ) {
			$product    = $options['kirki_ecommerce_product'] ?? array();
			$attributes = is_array( $product ) ? ( $product['attributes'] ?? array() ) : array();
			$parent     = $props['elements'][ $this->element['parentId'] ?? '' ] ?? array();
			$index      = array_search( $this->element['id'] ?? '', $parent['children'] ?? array(), true );

			$instance = $props['elements'][ $this->element['children'][0] ?? '' ] ?? array();
			if ( false !== $index && is_array( $attributes ) && 'instance' === ( $instance['name'] ?? '' ) ) {
				$asset_id  = $instance['properties']['assetId'] ?? '';
				$attribute = $this->attribute_for_selector( $attributes, (string) $asset_id, (int) $index );
				if ( $attribute ) {
					$options['kirki_ecommerce_attribute'] = $attribute;
				}
			}
		}

		$settings = $this->element['properties']['settings'] ?? array();
		$options['kirki_ecommerce_variant_settings'] = array(
			'currentVariantLabel' => (bool) ( $settings['currentVariantLabel'] ?? true ),
			'hideUnavailable'     => (bool) ( $settings['hideUnavailable'] ?? false ),
		);
		$props['options'] = $options;

		return parent::render( $props );
	}

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$attribute_id = (int) ( $options['kirki_ecommerce_attribute']['id'] ?? 0 );
		if ( $attribute_id > 0 ) {
			$tags->set_attribute( 'data-attribute-id', (string) $attribute_id );
		}
	}

	/** The attribute's selected value, or its first value. */
	public static function selected_value( array $attribute ): array {
		$values = $attribute['values'] ?? array();
		foreach ( $values as $value ) {
			if ( (int) ( $value['id'] ?? 0 ) === (int) ( $attribute['selected_value_id'] ?? 0 ) ) {
				return $value;
			}
		}

		return $values[0] ?? array();
	}

	/** Choose the product attribute represented by a color or list selector. */
	private function attribute_for_selector( array $attributes, string $asset_id, int $index ): array {
		$type      = 'variant-color' === $asset_id ? 'color' : 'list';
		$attribute = $attributes[ $index ] ?? array();
		if ( $type === ( $attribute['type'] ?? '' ) ) {
			return $attribute;
		}

		foreach ( $attributes as $candidate ) {
			if ( $type === ( $candidate['type'] ?? '' ) ) {
				return $candidate;
			}
		}

		return array();
	}
}

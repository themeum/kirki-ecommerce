<?php
/** Populates a selector asset with the current product attribute's values. */
namespace Kirki\EcommerceElements\TemplatePopulators;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantSelectorTemplate {
	/** Populate only the color and list selector assets. */
	public static function populate_if_supported( array $template, string $asset_id, $attribute ): array {
		if ( ! in_array( $asset_id, array( 'variant-color', 'variant-list' ), true ) || ! is_array( $attribute ) ) {
			return $template;
		}

		return self::populate( $template, $attribute );
	}

	/** Choose the product attribute represented by a color or list selector. */
	public static function attribute_for_selector( array $attributes, string $asset_id, int $index ): array {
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

	/** Replace the template's example option with the product attribute values. */
	public static function populate( array $template, array $attribute ): array {
		$values = $attribute['values'] ?? array();
		if ( empty( $values ) || empty( $template['blocks'] ) ) {
			return $template;
		}

		$blocks = &$template['blocks'];
		$group  = null;
		foreach ( $blocks as $id => $block ) {
			if ( 'kirki-ecom-items' === ( $block['name'] ?? '' ) && 'variant-group' === ( $block['properties']['type'] ?? '' ) ) {
				$group = $id;
				break;
			}
		}
		if ( null === $group || empty( $blocks[ $group ]['children'][0] ) ) {
			return $template;
		}

		$item_id = $blocks[ $group ]['children'][0];
		$item    = $blocks[ $item_id ];
		$text_id = $item['children'][0] ?? null;
		$text    = $text_id ? ( $blocks[ $text_id ] ?? null ) : null;
		$selected_id = (int) ( $attribute['selected_value_id'] ?? 0 );
		$selected    = null;
		foreach ( $values as $value ) {
			if ( (int) ( $value['id'] ?? 0 ) === $selected_id ) {
				$selected = $value;
				break;
			}
		}
		$selected = $selected ?? $values[0];

		$state = $blocks[ $blocks[ $group ]['parentId'] ] ?? array();
		$state_id = $blocks[ $group ]['parentId'];
		$blocks[ $state_id ]['properties']['attributes']['data-attribute-id'] = (string) (int) ( $attribute['id'] ?? 0 );
		foreach ( $state['children'] ?? array() as $child_id ) {
			if ( $child_id === $group || empty( $blocks[ $child_id ]['children'] ) ) {
				continue;
			}
			$label_ids = $blocks[ $child_id ]['children'];
			if ( isset( $blocks[ $label_ids[0] ]['properties']['contents'] ) ) {
				$blocks[ $label_ids[0] ]['properties']['contents'] = array( (string) ( $attribute['name'] ?? '' ) . ':' );
			}
			if ( isset( $blocks[ $label_ids[1] ]['properties']['contents'] ) ) {
				$blocks[ $label_ids[1] ]['properties']['contents'] = array( (string) ( $selected['value'] ?? '' ) );
				$blocks[ $label_ids[1] ]['properties']['attributes']['data-variant-current-value'] = '';
			}
			break;
		}

		$blocks[ $group ]['children'] = array();
		foreach ( $values as $index => $value ) {
			$new_id   = 0 === $index ? $item_id : wp_unique_id( 'k-ecom-' );
			$new_item = $item;
			$new_item['id'] = $new_id;
			$new_item['parentId'] = $group;
			$new_item['customTitle'] = (string) ( $value['value'] ?? '' );
			$new_item['properties']['attributes']['aria-label'] = esc_attr( (string) ( $value['value'] ?? '' ) );
			$new_item['properties']['settings']['state'] = (int) ( $value['id'] ?? 0 ) === (int) ( $selected['id'] ?? 0 ) ? 'active' : 'default';
			$new_item['properties']['settings']['valueId'] = (int) ( $value['id'] ?? 0 );
			$new_item['properties']['settings']['color'] = sanitize_hex_color( (string) ( $value['color'] ?? '' ) ) ?: '';
			$new_item['properties']['attributes']['data-variant-state'] = $new_item['properties']['settings']['state'];
			$new_item['properties']['attributes']['data-variant-value-id'] = (string) (int) ( $value['id'] ?? 0 );
			$new_item['properties']['attributes']['aria-pressed'] = 'active' === $new_item['properties']['settings']['state'] ? 'true' : 'false';

			if ( $text ) {
				$new_text_id = 0 === $index ? $text_id : wp_unique_id( 'k-ecom-' );
				$new_text    = $text;
				$new_text['id'] = $new_text_id;
				$new_text['parentId'] = $new_id;
				$new_text['properties']['contents'] = array( (string) ( $value['value'] ?? '' ) );
				$blocks[ $new_text_id ] = $new_text;
				$new_item['children'] = array( $new_text_id );
			}

			$blocks[ $new_id ] = $new_item;
			$blocks[ $group ]['children'][] = $new_id;
		}

		return $template;
	}
}

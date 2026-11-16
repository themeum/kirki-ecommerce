<?php
/** Product variants group renderer. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantsItems extends EcomItems {
	use RendersLibraryAsset;

	public function render( array $props ): string {
		$has_product = ! empty( $props['options']['kirki_ecommerce_product'] );
		$product    = $props['options']['kirki_ecommerce_product'] ?? array();
		$attributes = is_array( $product ) ? ( $product['attributes'] ?? array() ) : array();
		if ( empty( $attributes ) ) {
			return $has_product ? '' : parent::render( $props );
		}

		$templates = array();
		foreach ( $this->element['children'] ?? array() as $child_id ) {
			$child    = $props['elements'][ $child_id ] ?? array();
			$item     = 'instance' === ( $child['name'] ?? '' ) ? null : $child;
			$instance = $item ? ( $props['elements'][ $item['children'][0] ?? '' ] ?? array() ) : $child;
			$type     = $instance['properties']['assetId'] ?? '';
			if ( in_array( $type, array( 'variant-color', 'variant-list' ), true ) ) {
				$templates[ $type ] = array( $item, $instance );
			}
		}
		if ( empty( $templates ) ) {
			return '';
		}
		$children = '';
		foreach ( $attributes as $attribute ) {
			$type = 'color' === ( $attribute['type'] ?? '' ) ? 'variant-color' : 'variant-list';
			if ( empty( $attribute['values'] ) || empty( $templates[ $type ] ) ) {
				continue;
			}

			list( $item, $instance ) = $templates[ $type ];
			$options = $props['options'] ?? array();
			$options['kirki_ecommerce_attribute'] = $attribute;
			$asset_html = $this->render_library_asset( $instance['properties'], $options );
			if ( '' === $asset_html ) {
				continue;
			}

			if ( $item ) {
				$item['id'] = wp_unique_id( 'k-ecom-' );
				unset( $item['children'] );
				$item_props = $props;
				$item_props['options'] = $options;
				$item_html = ItemFactory::make( $item )->render( $item_props );
				$children .= $this->insert_content( $item_html, $asset_html );
			} else {
				$instance['id'] = wp_unique_id( 'k-ecom-' );
				$instance_html = (string) call_user_func( $props['generate_element'], $instance, $options );
				$children .= $this->insert_content( $instance_html, $asset_html );
			}
		}
		if ( '' === $children ) {
			return '';
		}

		$group = $this->element;
		$group['id'] = wp_unique_id( 'k-ecom-' );
		unset( $group['children'] );
		$html = ( new EcomItems( $group ) )->render( $props );

		return $this->insert_content( $html, $children );
	}

	private function insert_content( string $html, string $content ): string {
		$closing_tag = strrpos( $html, '</' );
		if ( false === $closing_tag ) {
			return $html;
		}

		return substr( $html, 0, $closing_tag ) . $content . substr( $html, $closing_tag );
	}
}

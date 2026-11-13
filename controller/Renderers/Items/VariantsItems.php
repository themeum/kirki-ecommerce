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
		$product    = $props['options']['kirki_ecommerce_product'] ?? array();
		$attributes = is_array( $product ) ? ( $product['attributes'] ?? array() ) : array();
		if ( empty( $attributes ) ) {
			return parent::render( $props );
		}

		$templates = array();
		foreach ( $this->element['children'] ?? array() as $child_id ) {
			$item     = $props['elements'][ $child_id ] ?? array();
			$instance = $props['elements'][ $item['children'][0] ?? '' ] ?? array();
			$type     = $instance['properties']['assetId'] ?? '';
			if ( in_array( $type, array( 'variant-color', 'variant-list' ), true ) ) {
			$templates[ $type ] = array( $item, $instance['properties'] );
			}
		}
		if ( empty( $templates ) ) {
			return parent::render( $props );
		}
		$children = '';
		foreach ( $attributes as $attribute ) {
			$type = 'color' === ( $attribute['type'] ?? '' ) ? 'variant-color' : 'variant-list';
			if ( empty( $attribute['values'] ) || empty( $templates[ $type ] ) ) {
				continue;
			}

			list( $item, $reference ) = $templates[ $type ];
			$options = $props['options'] ?? array();
			$options['kirki_ecommerce_attribute'] = $attribute;
			$asset_html = $this->render_library_asset( $reference, $options );
			if ( '' === $asset_html ) {
				continue;
			}

			$item['id'] = wp_unique_id( 'k-ecom-' );
			unset( $item['children'] );
			$item_props = $props;
			$item_props['options'] = $options;
			$item_html = ItemFactory::make( $item )->render( $item_props );
			$children .= $this->insert_content( $item_html, $asset_html );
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

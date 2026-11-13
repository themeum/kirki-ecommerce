<?php
/** Product variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use Kirki\EcommerceElements\TemplatePopulators\VariantSelectorTemplate;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantItem extends EcomItem {
	public function render( array $props ): string {
		if ( ! empty( $props['options']['kirki_ecommerce_attribute'] ) ) {
			return parent::render( $props );
		}

		$product    = $props['options']['kirki_ecommerce_product'] ?? array();
		$attributes = is_array( $product ) ? ( $product['attributes'] ?? array() ) : array();
		$parent     = $props['elements'][ $this->element['parentId'] ?? '' ] ?? array();
		$index      = array_search( $this->element['id'] ?? '', $parent['children'] ?? array(), true );

		if ( false !== $index && is_array( $attributes ) ) {
			$instance  = $props['elements'][ $this->element['children'][0] ?? '' ] ?? array();
			$asset_id  = $instance['properties']['assetId'] ?? '';
			$attribute = VariantSelectorTemplate::attribute_for_selector( $attributes, (string) $asset_id, (int) $index );
			if ( $attribute ) {
				$props['options']['kirki_ecommerce_attribute'] = $attribute;
			}
		}

		return parent::render( $props );
	}

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$attribute_id = (int) ( $options['kirki_ecommerce_attribute']['id'] ?? 0 );
		if ( $attribute_id > 0 ) {
			$tags->set_attribute( 'data-attribute-id', (string) $attribute_id );
		}
	}
}

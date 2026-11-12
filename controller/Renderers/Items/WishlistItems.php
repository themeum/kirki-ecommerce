<?php
/** The products in the visitor's wishlist (kirki-ecom-items type wishlist). */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Without a wishlist (the editor, the hidden footer copy, guests) the items render as designed.
 *
 * With kirki_ecommerce_wishlist (GlobalAssetController), the first child is the design of one
 * product: it renders once per wishlisted product with that product as kirki_ecommerce_product,
 * and replaces the sample children.
 */
class WishlistItems extends EcomItems {
	public function render( array $props ): string {
		$html    = parent::render( $props );
		$options = $props['options'] ?? array();

		if ( ! isset( $options['kirki_ecommerce_wishlist'] ) ) {
			return $html;
		}

		$first_child_id = $this->element['children'][0] ?? '';
		$first_child    = $props['elements'][ $first_child_id ] ?? null;
		if ( ! $first_child ) {
			return $html;
		}

		$inner = '';
		foreach ( $options['kirki_ecommerce_wishlist'] as $product ) {
			$item_props                                       = $props;
			$item_props['options']['kirki_ecommerce_product'] = $product;

			$inner .= ItemFactory::make( $first_child )->render( $item_props );
		}

		return $this->replace_inner_html( $html, $inner );
	}
}

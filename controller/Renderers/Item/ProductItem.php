<?php
/** Product collection item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductItem extends EcomItem {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$product = $options['kirki_ecommerce_product'] ?? array();
		$id      = is_array( $product ) ? (int) ( $product['id'] ?? 0 ) : 0;

		if ( $id > 0 ) {
			$tags->set_attribute( 'data-product-id', (string) $id );
		}
	}
}

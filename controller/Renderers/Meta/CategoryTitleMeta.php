<?php
/** Product category title renderer. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CategoryTitleMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$category = $options['kirki_ecommerce_category'] ?? array();
		if ( is_array( $category ) && isset( $category['title'] ) ) {
			return (string) $category['title'];
		}

		$product = $this->product( $options );

		return isset( $product['category_title'] ) ? (string) $product['category_title'] : null;
	}
}

<?php
/** Product short description. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads kirki_ecommerce_product.short_description, as plain text. */
class DescriptionMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$product = $this->product( $options );
		if ( ! isset( $product['short_description'] ) ) {
			return null;
		}

		return wp_strip_all_tags( (string) $product['short_description'] );
	}
}

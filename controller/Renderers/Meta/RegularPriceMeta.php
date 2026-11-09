<?php
/** Regular product price renderer. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RegularPriceMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$product = $this->product( $options );

		return isset( $product['display_price'] ) ? (string) $product['display_price'] : null;
	}
}

<?php
/** Regular product price renderer. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RegularPriceMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		return self::regular_price( $this->product( $options ) );
	}

	/** Formatted regular price from the current product, or null when it is unavailable. */
	public static function regular_price( array $product ): ?string {
		return isset( $product['display_price'] ) ? (string) $product['display_price'] : null;
	}
}

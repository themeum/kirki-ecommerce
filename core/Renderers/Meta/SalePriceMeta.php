<?php
/** Sale product price renderer. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SalePriceMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		return self::sale_price( $this->product( $options ) );
	}

	/** Formatted sale price from the current product, or null when it is unavailable. */
	public static function sale_price( array $product ): ?string {
		return isset( $product['display_sale_price'] ) ? (string) $product['display_sale_price'] : null;
	}
}

<?php
/** Product brand title renderer. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BrandTitleMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$brand = $options['kirki_ecommerce_brand'] ?? array();

		return is_array( $brand ) && isset( $brand['title'] ) ? (string) $brand['title'] : null;
	}
}

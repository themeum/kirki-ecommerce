<?php
/** Symbol used by the current product's display price. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CurrencyMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$product = $this->product( $options );

		return $product ? (string) ( $product['currency_symbol'] ?? '' ) : null;
	}
}

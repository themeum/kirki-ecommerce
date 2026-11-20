<?php
/** Currency code the cart's prices are shown in, e.g. USD. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads kirki_ecommerce_cart.currency.display_code (a CartResource array). */
class CartCurrencyMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$code = $options['kirki_ecommerce_cart']['currency']['display_code'] ?? null;

		return null !== $code ? (string) $code : null;
	}
}

<?php
/** Cart item price renderer: the line's unit price, formatted. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads kirki_ecommerce_cart_item (a CartResource line, set by CartItem). The sale price wins. */
class CartItemPriceMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$product = $options['kirki_ecommerce_cart_item']['product'] ?? array();
		$price   = $product['display_sale_price_money_object']['display'] ?? $product['display_price_money_object']['display'] ?? null;

		return null !== $price ? (string) $price : null;
	}
}

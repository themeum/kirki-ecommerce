<?php
/** Amount-only cart prices and the money objects their currency symbols come from. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Resource\ProductResource;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CartPriceAmountMeta extends EcomMeta {
	private const PRICING_FIELDS = array(
		'cart-subtotal-amount' => 'display_items_subtotal_money_object',
		'cart-total-amount'    => 'display_total_money_object',
		'shipping-price-amount' => 'display_shipping_amount_money_object',
		'tax-price-amount'     => 'display_tax_total_money_object',
	);

	protected function value( array $options ): ?string {
		$money = self::money( $options, $this->type );
		$price = $money['display'] ?? null;

		return null === $price ? null : ProductResource::price_amount( (string) $price, (string) ( $money['currency']['symbol'] ?? '' ) );
	}

	/** Pick the same display money object for the amount and its symbol. */
	public static function money( array $options, string $type ): ?array {
		if ( 'cart-item-price-amount' === $type ) {
			$line    = $options['kirki_ecommerce_cart_item'] ?? array();
			$product = $line['product'] ?? array();

			foreach ( array( $line['display_subtotal_money_object'] ?? null, $product['display_sale_price_money_object'] ?? null, $product['display_price_money_object'] ?? null ) as $money ) {
				if ( isset( $money['display'] ) ) {
					return $money;
				}
			}
			return null;
		}

		$cart    = $options['kirki_ecommerce_cart'] ?? array();
		$pricing = $cart['pricing'] ?? array();
		if ( ( 'shipping-price-amount' === $type && empty( $cart['shipping_method'] ) )
			|| ( 'tax-price-amount' === $type && empty( $pricing['tax_lines'] ) ) ) {
			return null;
		}

		$field = self::PRICING_FIELDS[ $type ] ?? '';
		return $pricing[ $field ] ?? null;
	}
}

<?php
/** The current visitor's cart from the kirki-ecommerce plugin. */
namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Constants\Cart as CartConstants;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Resources\Cart\CartResource as EcommerceCartResource;
use Kirki\Ecommerce\App\Services\CartService;

use function Kirki\Ecommerce\Framework\app;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cart is the plugin's CartResource as an array (render option kirki_ecommerce_cart). The types
 * list the keys the renderers read; the plugin's resource has more.
 *
 * @phpstan-type Money array{
 *     display: string,                // formatted, e.g. '৳30.00'
 *     currency: array{code: string, symbol: string}, // e.g. BDT, ৳
 * }
 *
 * @phpstan-type CartLineProduct array{
 *     variant_id: int,                // e.g. 11
 *     attributes: list<string>,       // the variant's values, e.g. ['Red', 'L'] (CartItemVariantMeta)
 *     media?: mixed,                  // line image (ProductImageMeta)
 *     display_price_money_object?: Money,
 *     display_sale_price_money_object?: Money,
 *     track_inventory?: bool,
 *     allow_back_order?: bool,
 *     available_quantity?: int,
 *     has_limit_per_order?: bool,
 *     max_per_order?: int|null,
 *     is_available?: bool,            // false: "No longer available"
 *     in_stock?: bool,                // false: "Out of stock"
 * }
 *
 * @phpstan-type CartLine array{
 *     id: int,                        // cart item id, e.g. 101 (PUT / DELETE cart/items/{id})
 *     quantity: int,
 *     display_subtotal_money_object?: Money, // CartItemPriceMeta
 *     product: CartLineProduct,
 * }
 *
 * @phpstan-type Cart array{
 *     items: list<CartLine>,          // CartItem renders one per line (render option kirki_ecommerce_cart_item)
 *     items_count: int,               // CartCountMeta
 *     currency: array{
 *         code: string,               // e.g. 'BDT'
 *         base_code: string,
 *         display_code: string,
 *     },
 *     shipping_method?: mixed,        // ShippingPriceMeta shows once it is set
 *     pricing: array{
 *         display_items_subtotal_money_object: Money,   // CartSubtotalMeta
 *         display_total_money_object: Money,            // CartTotalMeta; its currency for CurrencyMeta
 *         display_shipping_amount_money_object?: Money, // ShippingPriceMeta
 *         tax_lines?: list<mixed>,                      // TaxPriceMeta shows when not empty
 *         display_tax_total_money_object?: Money,       // TaxPriceMeta
 *     },
 * }
 */
class CartResource {
	/**
	 * Request header the frontend scripts send the guest cart token in.
	 *
	 * @return string '' without the cart module.
	 */
	public static function token_header(): string {
		return class_exists( CartConstants::class ) ? CartConstants::HEADER_TOKEN : '';
	}

	/**
	 * The visitor's cart, found like the plugin's cart API does: the logged-in user, else the
	 * cart token cookie, else the token header.
	 *
	 * @param string $header_token The token_header() request header, if any.
	 * @return Cart|null null without the cart module; an empty cart when the visitor has none.
	 */
	public static function current( string $header_token = '' ): ?array {
		if ( ! class_exists( CartService::class ) ) {
			return null;
		}

		$token = isset( $_COOKIE[ CartConstants::COOKIE_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ CartConstants::COOKIE_TOKEN ] ) ) : $header_token;
		$user  = get_current_user_id();
		$cart  = app( CartService::class )->get_cart( $user ? $user : null, '' !== $token ? $token : null );

		if ( ! $cart ) {
			return self::empty_cart();
		}

		return (array) json_decode( wp_json_encode( EcommerceCartResource::make( $cart ) ), true );
	}

	/**
	 * A cart without lines, with zero subtotal and total, so the cart metas show 0 instead of their sample text.
	 *
	 * @return Cart
	 */
	private static function empty_cart(): array {
		$display = Money::resolve_display_currency();
		$base    = Money::get_base_currency();
		$zero    = (array) json_decode( wp_json_encode( Money::prepare_amount_object_from_minor( 0, $base, $display ) ), true );

		return array(
			'items'       => array(),
			'items_count' => 0,
			'currency'    => array(
				'code'         => $base,
				'base_code'    => $base,
				'display_code' => $display,
			),
			'pricing'     => array(
				'display_items_subtotal_money_object' => $zero,
				'display_total_money_object'          => $zero,
			),
		);
	}
}

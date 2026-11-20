<?php
/** The current visitor's cart and wishlist, and a product, as render options for the renderers. */
namespace Kirki\EcommerceElements\GlobalAssets;

use Kirki\Ecommerce\App\Constants\Cart;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Resources\Cart\CartResource;
use Kirki\Ecommerce\App\Resources\Wishlist\WishlistResource;
use Kirki\Ecommerce\App\Services\CartService;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Services\WishlistService;
use Kirki\EcommerceElements\Collections\ProductCollection;

use function Kirki\Ecommerce\Framework\app;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read through the ecommerce plugin's services and resources. Every method returns an empty
 * value when the plugin is not active.
 */
class ShopperData {
	/**
	 * The visitor's cart, found like the plugin's cart API does: the logged-in user, else the
	 * cart token cookie, else the token header.
	 *
	 * @param string $header_token The kecom-cart-token request header, if any.
	 * @return array|null A CartResource array (items, pricing, items_count, ...); an empty cart (empty_cart()) without one.
	 */
	public static function cart( string $header_token = '' ): ?array {
		if ( ! class_exists( CartService::class ) ) {
			return null;
		}

		$token = isset( $_COOKIE[ Cart::COOKIE_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ Cart::COOKIE_TOKEN ] ) ) : $header_token;
		$user  = get_current_user_id();
		$cart  = app( CartService::class )->get_cart( $user ? $user : null, '' !== $token ? $token : null );

		if ( ! $cart ) {
			return self::empty_cart();
		}

		return (array) json_decode( wp_json_encode( CartResource::make( $cart ) ), true );
	}

	/** A cart without lines, with zero subtotal and total, so the cart metas show 0 instead of their sample text. */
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

	/**
	 * The logged-in visitor's wishlist, each entry shaped like a product collection item so the
	 * product metas read it (title, display_price, display_sale_price, ...).
	 *
	 * @return array|null null for guests (no wishlist).
	 */
	public static function wishlist(): ?array {
		$user = get_current_user_id();
		if ( ! $user || ! class_exists( WishlistService::class ) ) {
			return null;
		}

		$rows = WishlistResource::collection( app( WishlistService::class )->get_for_user( $user ) );
		$rows = (array) json_decode( wp_json_encode( $rows ), true );

		$products = array();
		foreach ( $rows as $row ) {
			$products[] = array(
				'id'                 => (int) ( $row['product_id'] ?? 0 ),
				'title'              => (string) ( $row['title'] ?? '' ),
				'slug'               => (string) ( $row['slug'] ?? '' ),
				'image'              => (string) ( $row['image_url'] ?? '' ),
				'url'                => (string) ( $row['product_url'] ?? '' ),
				'category_title'     => (string) ( $row['category_name'] ?? '' ),
				'display_price'      => (string) ( $row['formatted_regular_price'] ?? '' ),
				'display_sale_price' => ! empty( $row['in_sale'] ) ? (string) ( $row['display_price'] ?? '' ) : '',
				'default_variant_id' => (int) ( $row['variant_id'] ?? 0 ),
			);
		}

		return $products;
	}

	/**
	 * Variant ids in the logged-in visitor's wishlist. Cached per request, for the
	 * add-to-wishlist state of every product card on the page.
	 *
	 * @return int[]
	 */
	public static function wishlisted_variant_ids(): array {
		static $ids = null;

		if ( null === $ids ) {
			$ids = array();
			foreach ( self::wishlist() ?? array() as $product ) {
				$ids[] = $product['default_variant_id'];
			}
		}

		return $ids;
	}

	/**
	 * A published product, shaped like a product collection item.
	 *
	 * @return array [] when it does not exist or is not published.
	 */
	public static function product( int $id ): array {
		if ( $id <= 0 || ! class_exists( ProductService::class ) ) {
			return array();
		}

		try {
			return (array) ( new ProductCollection() )->find_item( $id );
		} catch ( \Throwable $error ) {
			return array();
		}
	}
}

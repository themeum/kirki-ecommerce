<?php
/** Cart wrapper: gives the elements inside it the visitor's cart, one page of lines at a time. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\GlobalAssets\ShopperData;
use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * kirki-ecom-wrapper type cart-wrapper (cart page, floating cart, ...). Loads the visitor's cart
 * into kirki_ecommerce_cart when nothing above it did, so the cart lines (CartItem) and the cart
 * metas inside show it.
 *
 * Load-more pagination: settings.perPage (default 3) lines per page, and the ecom_cart_page query
 * arg (default 1) is how many pages show. CartItem renders only the first page * perPage lines.
 * The cart-show-more action carries the next page; cartWrapper.js renders the wrapper again with it.
 */
class CartWrapper extends EcomWrapper {
	/** Query arg and render option: pages of cart lines shown. */
	public const PAGE = 'ecom_cart_page';

	/** Render option: cart lines per page. */
	public const PER_PAGE = 'ecom_cart_per_page';

	private const DEFAULT_PER_PAGE = 3;

	public function render( array $props ): string {
		$options = $props['options'] ?? array();

		if ( ! isset( $options['kirki_ecommerce_cart'] ) ) {
			$cart = ShopperData::cart();
			if ( null !== $cart ) {
				$options['kirki_ecommerce_cart'] = $cart;
			}
		}

		$per_page = (int) ( $this->element['properties']['settings']['perPage'] ?? self::DEFAULT_PER_PAGE );
		$page     = absint( wp_unslash( $_GET[ self::PAGE ] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display paging.

		$options[ self::PER_PAGE ] = max( 1, $per_page );
		$options[ self::PAGE ]     = max( 1, $page );
		$props['options']          = $options;

		$tags = new WP_HTML_Tag_Processor( parent::render( $props ) );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-cart-page', (string) $options[ self::PAGE ] );
		}

		return $tags->get_updated_html();
	}

	/** Cart lines shown: page * perPage, null outside a cart wrapper (every line shows). */
	public static function line_limit( array $options ): ?int {
		if ( ! isset( $options[ self::PAGE ], $options[ self::PER_PAGE ] ) ) {
			return null;
		}

		return (int) $options[ self::PAGE ] * (int) $options[ self::PER_PAGE ];
	}

	/** Cart lines not shown yet, 0 outside a cart wrapper or without a cart. */
	public static function hidden_count( array $options ): int {
		$limit = self::line_limit( $options );
		if ( null === $limit || ! isset( $options['kirki_ecommerce_cart'] ) ) {
			return 0;
		}

		$lines = count( $options['kirki_ecommerce_cart']['items'] ?? array() );

		return max( 0, $lines - $limit );
	}

	protected function asset_id(): string {
		return 'cart-wrapper';
	}
}

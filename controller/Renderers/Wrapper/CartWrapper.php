<?php
/** Cart wrapper: gives the elements inside it the visitor's cart, one page of lines at a time. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * kirki-ecom-wrapper type cart-wrapper (cart page, floating cart, ...). The cart comes from above
 * in kirki_ecommerce_cart: CartWrapperInstance on a page, GlobalAssetController in a global asset.
 * It never loads the cart itself, so in the editor and Library Edit (no cart passed) the cart
 * lines (CartItem) and metas render as designed instead of the editing user's cart.
 *
 * Settings (CartWrapperSettings.js): { content: 'carts', limit, pagination }.
 * - limit: cart lines per page. Empty shows every line.
 * - pagination: '' shows only the first limit lines, 'load-more' / 'infinite-load' show more pages.
 *   The ecom_cart_page query arg (default 1) is how many pages show; CartItem renders page * limit
 *   lines. The cart-show-more action carries the next page and cartWrapper.js renders the wrapper
 *   again with it, on click or, for infinite-load, when the action scrolls into view.
 */
class CartWrapper extends EcomWrapper {
	/** Query arg and render option: pages of cart lines shown. */
	public const PAGE = 'ecom_cart_page';

	/** Render option: cart lines per page. */
	public const PER_PAGE = 'ecom_cart_per_page';

	/** Render option: the pagination setting ('', 'load-more' or 'infinite-load'). */
	public const PAGINATION = 'ecom_cart_pagination';

	public function render( array $props ): string {
		$options    = $props['options'] ?? array();
		$settings   = (array) ( $this->element['properties']['settings'] ?? array() );
		$limit      = absint( $settings['limit'] ?? 0 );
		$pagination = sanitize_key( (string) ( $settings['pagination'] ?? '' ) );
		$page       = absint( wp_unslash( $_GET[ self::PAGE ] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display paging.

		// Without a limit every line shows, so there is nothing to page.
		if ( $limit > 0 ) {
			$options[ self::PER_PAGE ]   = $limit;
			$options[ self::PAGE ]       = '' === $pagination ? 1 : max( 1, $page );
			$options[ self::PAGINATION ] = $pagination;
		}
		$props['options'] = $options;

		$tags = new WP_HTML_Tag_Processor( parent::render( $props ) );
		if ( $tags->next_tag() && $limit > 0 ) {
			$tags->set_attribute( 'data-cart-page', (string) $options[ self::PAGE ] );
			$tags->set_attribute( 'data-cart-pagination', $pagination );
		}

		return $tags->get_updated_html();
	}

	/** Cart lines shown: page * limit, null outside a cart wrapper or without a limit (every line shows). */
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

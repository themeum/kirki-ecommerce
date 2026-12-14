<?php

/** Cart wrapper: gives the elements inside it the visitor's cart, one page of lines at a time. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * kirki-ecom-wrapper type cart-wrapper (cart page, floating cart, ...). The cart comes from above
 * in kirki_ecommerce_cart: CartWrapperInstance on a page, GlobalAssetController in a global asset.
 * It never loads the cart itself, so in the editor and Library Edit (no cart passed) the cart
 * lines (CartItem) and metas render as designed instead of the editing user's cart.
 *
 * Settings (CartWrapperSettings.js): { content: 'carts', limit, pagination }.
 * - limit: cart lines per page. Empty shows every line; set, the rest loads page by page.
 * - pagination: 'load-more' or 'infinite-load' (the editor sets limit 10 when one is picked).
 *   The ecom_cart_page query arg (default 1) is how many pages show; CartItem renders page * limit
 *   lines. The cart-show-more action carries the next page and cartWrapper.js renders the wrapper
 *   again with it, on click or, for infinite-load, when the action scrolls into view.
 */
class CartWrapper extends EcomWrapper
{
    /** Query arg and render option: pages of cart lines shown. */
    public const PAGE = 'ecom_cart_page';

    /** Render option: cart lines per page. */
    public const PER_PAGE = 'ecom_cart_per_page';

    public function render(array $props): string
    {
        $options    = $props['options'] ?? [];
        $settings   = (array) ($this->element['properties']['settings'] ?? []);
        $limit      = absint($settings['limit'] ?? 0);
        $pagination = sanitize_key((string) ($settings['pagination'] ?? ''));
        $page       = absint(wp_unslash($_GET[static::PAGE] ?? 1)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display paging.

        // Without a limit every line shows, so there is nothing to page.
        if ($limit > 0) {
            $options[static::PER_PAGE] = $limit;
            $options[static::PAGE]     = max(1, $page);
        }
        $props['options'] = $options;

        $tags = new WP_HTML_Tag_Processor(parent::render($props));
        if ($tags->next_tag() && $limit > 0) {
            $tags->set_attribute('data-cart-page', (string) $options[static::PAGE]);
            $tags->set_attribute('data-cart-pagination', $pagination);
        }

        return $tags->get_updated_html();
    }

    /** Cart lines shown: page * limit, null outside a cart wrapper or without a limit (every line shows). */
    public static function line_limit(array $options): ?int
    {
        if (!isset($options[static::PAGE], $options[static::PER_PAGE])) {
            return null;
        }

        return (int) $options[static::PAGE] * (int) $options[static::PER_PAGE];
    }

    /** Cart lines not shown yet, 0 outside a cart wrapper or without a cart. */
    public static function hidden_count(array $options): int
    {
        $limit = static::line_limit($options);
        if (null === $limit || !isset($options['kirki_ecommerce_cart'])) {
            return 0;
        }

        $lines = count($options['kirki_ecommerce_cart']['items'] ?? []);

        return max(0, $lines - $limit);
    }

    protected function asset_id(): string
    {
        return 'cart-wrapper';
    }
}

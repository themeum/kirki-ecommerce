<?php

/** Live content of a global asset. */

namespace Kirki\EcommerceElements\Http\Controllers;

use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRegistry;
use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRenderer;
use Kirki\EcommerceElements\Resource\CartResource;
use Kirki\EcommerceElements\Resource\ProductResource;
use Kirki\EcommerceElements\Resource\WishlistResource;
use Kirki\Ecommerce\Framework\Http\Request;
use WP_Error;
use WP_REST_Response;

defined('ABSPATH') || exit;

class GlobalAssetController
{
    /**
     * GET /global-assets/{asset}?product_id=12&variant_id=5: the asset rendered with the visitor's data.
     * The preview script swaps it into the hidden footer copy (GlobalAssetRenderer).
     *
     * Every asset gets the same data, and each one shows what its elements read:
     * - kirki_ecommerce_cart     the visitor's cart (floating cart, mini cart, cart metas)
     * - kirki_ecommerce_wishlist the logged-in visitor's wishlist (mini wishlist), not set for guests
     * - kirki_ecommerce_product  the product of product_id (toasts, banners, quick view)
     * - kirki_ecommerce_cart_item the cart line of variant_id, the variant just added (toasts)
     * - assetState               'empty' for an empty cart, 'added' with variant_id, else 'default'.
     *                            The mini wishlist: 'empty' for an empty wishlist, else 'default'.
     *                            An asset without that state shows its first one.
     *
     * Public: it renders only registered global assets, with the visitor's own cart and wishlist.
     * Logged-in visitors are recognised through the X-WP-Nonce header. Not cached.
     *
     * @return WP_REST_Response|WP_Error {html: '<div ...>'}
     */
    public function show(Request $request)
    {
        $asset_id = sanitize_key((string) $request->route('asset'));
        if (!GlobalAssetRegistry::has($asset_id)) {
            return new WP_Error('kirki_ecommerce_unknown_global_asset', __('Unknown global asset.', 'kirki-ecommerce'), ['status' => 404]);
        }

        $options = ['assetState' => 'default'];

        $variant_id = (int) $request->get('variant_id');

        // Only the floating cart shows free shipping (its free-shipping instance).
        $with_free_shipping = 'floating-cart' === $asset_id;
        $cart               = CartResource::current($this->cart_token($request), $with_free_shipping);
        if (null !== $cart) {
            $options['kirki_ecommerce_cart'] = $cart;

            $line = $this->cart_line($cart, $variant_id);
            if ($line) {
                $options['kirki_ecommerce_cart_item'] = $line;
                $options['assetState']                = 'added';
            }

            if (empty($cart['items'])) {
                $options['assetState'] = 'empty';
            }
        }

        $wishlist = WishlistResource::current();
        if (null !== $wishlist) {
            $options['kirki_ecommerce_wishlist'] = $wishlist;
        }

        if ('mini-wishlist' === $asset_id) {
            $options['assetState'] = empty($wishlist) ? 'empty' : 'default';
        }

        $product = ProductResource::find((int) $request->get('product_id'));
        if ($product) {
            $options['kirki_ecommerce_product'] = $product;
        }

        $html     = (new GlobalAssetRenderer())->render($asset_id, $options);
        $response = new WP_REST_Response(['html' => $html]);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    /** The cart line of a variant, [] when it is not in the cart. */
    protected function cart_line(array $cart, int $variant_id): array
    {
        if ($variant_id <= 0) {
            return [];
        }

        foreach ($cart['items'] ?? [] as $line) {
            if ((int) ($line['product']['variant_id'] ?? 0) === $variant_id) {
                return $line;
            }
        }

        return [];
    }

    protected function cart_token(Request $request): string
    {
        $header = CartResource::token_header();
        if ('' === $header) {
            return '';
        }

        return sanitize_text_field((string) $request->header($header));
    }
}

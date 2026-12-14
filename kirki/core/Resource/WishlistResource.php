<?php

/** The logged-in visitor's wishlist from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Resources\Wishlist\WishlistResource as EcommerceWishlistResource;
use Kirki\Ecommerce\App\Services\WishlistService;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * Each wishlist entry has the ProductResource Product fields the product metas read, so the same
 * product item renders it (render option kirki_ecommerce_wishlist, wishlist collection items).
 *
 * @phpstan-type WishlistProduct array{
 *     id: int,                        // product id, e.g. 2
 *     title: string,                  // e.g. 'Cotton Tote'
 *     slug: string,                   // e.g. 'cotton-tote'
 *     image: string,                  // image URL
 *     url: string,                    // product page URL
 *     category_title: string,         // e.g. 'Totes'
 *     display_price: string,          // regular price, formatted, e.g. '৳24.00'
 *     display_sale_price: string,     // formatted; '' when not on sale
 *     display_price_amount: string,   // display_price without its symbol, e.g. '24.00'
 *     display_sale_price_amount: string, // display_sale_price without its symbol
 *     currency: string,               // code of the prices, e.g. 'BDT' (CurrencyMeta)
 *     currency_symbol: string,        // e.g. '৳' (CurrencyMeta)
 *     default_variant_id: int,        // the wishlisted variant
 * }
 */
class WishlistResource
{
    /**
     * The logged-in visitor's wishlist.
     *
     * @return list<WishlistProduct>|null null for guests (no wishlist) or without the wishlist module.
     */
    public static function current(): ?array
    {
        $user = get_current_user_id();
        if (!$user || !class_exists(WishlistService::class)) {
            return null;
        }

        $rows = EcommerceWishlistResource::collection(app(WishlistService::class)->get_for_user($user));
        $rows = (array) json_decode(wp_json_encode($rows), true);
        // The plugin resource formats the prices in this currency but does not return its code or symbol.
        $currency = (string) Money::resolve_display_currency();
        $symbol   = (string) MoneyManager::get_currency_symbol($currency);

        $products = [];
        foreach ($rows as $row) {
            // The wishlisted variant's prices, formatted in the display currency.
            $display_price = (string) ($row['formatted_regular_price'] ?? '');
            $sale_price    = !empty($row['in_sale']) ? (string) ($row['display_price'] ?? '') : '';
            $products[]    = [
                'id'                 => (int) ($row['product_id'] ?? 0),
                'title'              => (string) ($row['title'] ?? ''),
                'slug'               => (string) ($row['slug'] ?? ''),
                'image'              => (string) ($row['image_url'] ?? ''),
                'url'                => (string) ($row['product_url'] ?? ''),
                'category_title'     => (string) ($row['category_name'] ?? ''),
                'display_price'      => $display_price,
                'display_sale_price' => $sale_price,
                'display_price_amount'      => ProductResource::price_amount($display_price, $symbol),
                'display_sale_price_amount' => ProductResource::price_amount($sale_price, $symbol),
                'currency'           => $currency,
                'currency_symbol'    => $symbol,
                'default_variant_id' => (int) ($row['variant_id'] ?? 0),
            ];
        }

        return $products;
    }

    /**
     * Variant ids in the visitor's wishlist. Cached per request, for the add-to-wishlist state of
     * every product card on the page.
     *
     * @return list<int>
     */
    public static function variant_ids(): array
    {
        static $ids = null;

        if (null === $ids) {
            $ids = [];
            foreach (static::current() ?? [] as $product) {
                $ids[] = $product['default_variant_id'];
            }
        }

        return $ids;
    }
}

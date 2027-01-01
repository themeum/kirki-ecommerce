<?php

/** The ecommerce assets that are rendered once per page, hidden, before </body>. */

namespace Kirki\EcommerceElements\GlobalAssets;

defined('ABSPATH') || exit;

/**
 * Global assets: toasts, banners, carts and panels that an action opens after a click.
 * Their structure, styles and settings are the user's asset; this list only says which assets
 * are global. A renderer that may open one calls use(), and GlobalAssetRenderer prints every
 * used one in the footer.
 */
class GlobalAssetRegistry
{
    public const ASSETS = [
        'cart-success-toast',
        'cart-fail-toast',
        'cart-success-banner',
        'cart-fail-banner',
        'floating-cart',
        'mini-cart-overlay',
        'wishlist-success-toast',
        'wishlist-fail-toast',
        'wishlist-success-banner',
        'wishlist-fail-banner',
        'mini-wishlist',
        'login-prompt-overlay',
        'quick-view-side-panel',
        'quick-view-popup',
        'quick-view-bottom-drawer',
        'quick-view-card-overlay',
        'review-form-popup',
        'delete-review',
    ];

    /** @var string[] Asset ids used on this page, in order of first use. */
    protected static $used = [];

    public static function has(string $asset_id): bool
    {
        return in_array($asset_id, static::ASSETS, true);
    }

    /** Marks a global asset as needed on this page. Ids that are not global are ignored. */
    public static function use(string $asset_id)
    {
        if (static::has($asset_id) && !in_array($asset_id, static::$used, true)) {
            static::$used[] = $asset_id;
        }
    }

    /** @return string[] */
    public static function used(): array
    {
        return static::$used;
    }

    /** The library reference of a global asset; its accepted default variant. */
    public static function reference(string $asset_id): array
    {
        return [
            'library'  => 'ecommerce',
            'sourceId' => 'kirki-ecommerce',
            'assetId'  => $asset_id,
        ];
    }
}
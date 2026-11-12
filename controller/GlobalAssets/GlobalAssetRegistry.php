<?php
/** The ecommerce assets that are rendered once per page, hidden, before </body>. */
namespace Kirki\EcommerceElements\GlobalAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global assets: toasts, banners, carts and panels that an action opens after a click.
 * Their structure, styles and settings are the user's asset; this list only says which assets
 * are global. A renderer that may open one calls use(), and GlobalAssetRenderer prints every
 * used one in the footer.
 */
class GlobalAssetRegistry {
	public const ASSETS = array(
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
	);

	/** @var string[] Asset ids used on this page, in order of first use. */
	private static $used = array();

	public static function has( string $asset_id ): bool {
		return in_array( $asset_id, self::ASSETS, true );
	}

	/** Marks a global asset as needed on this page. Ids that are not global are ignored. */
	public static function use( string $asset_id ) {
		if ( self::has( $asset_id ) && ! in_array( $asset_id, self::$used, true ) ) {
			self::$used[] = $asset_id;
		}
	}

	/** @return string[] */
	public static function used(): array {
		return self::$used;
	}

	/** The library reference of a global asset; its accepted default variant. */
	public static function reference( string $asset_id ): array {
		return array(
			'library'  => 'ecommerce',
			'sourceId' => 'kirki-ecommerce',
			'assetId'  => $asset_id,
		);
	}
}

<?php
/** Picks the renderer of a kirki-ecom-wrapper element by its asset ID. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WrapperFactory {
	/** Asset IDs supported by the wrapper renderer. */
	private const WRAPPERS = array(
		'floating-cart'         => FloatingCartWrapper::class,
		'mini-cart-overlay'     => MiniCartOverlayWrapper::class,
		'cart-success-toast'    => CartSuccessToastWrapper::class,
		'cart-success-banner'   => CartSuccessBannerWrapper::class,
		'cart-success-response' => CartSuccessResponseWrapper::class,
		'cart-fail-toast'       => CartFailToastWrapper::class,
		'cart-fail-banner'      => CartFailBannerWrapper::class,
	);

	public static function make( array $element ): EcomWrapper {
		$asset_id = (string) ( $element['properties']['assetId'] ?? '' );
		$class    = self::WRAPPERS[ $asset_id ] ?? EcomWrapper::class;

		return new $class( $element );
	}
}

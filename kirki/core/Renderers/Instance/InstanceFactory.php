<?php
/** Picks the renderer of an ecommerce library instance by its asset. */
namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InstanceFactory {
	public const ELEMENT_NAME = 'instance';

	/** Asset IDs => renderer. Other assets render with EcomInstance. */
	private const INSTANCES = array(
		'add-to-cart'      => AddToCartInstance::class,
		'add-to-wishlist'  => AddToWishlistInstance::class,
		'cart-item'        => CartItemInstance::class,
		'cart-wrapper'     => CartWrapperInstance::class,
		'free-shipping'    => FreeShippingInstance::class,
		'product-price'    => ProductPriceInstance::class,
		'product-ribon'    => ProductRibbonInstance::class,
		'quantity-stepper' => QuantityStepperInstance::class,
		'variant-color'    => VariantInstance::class,
		'variant-list'     => VariantInstance::class,
		'view-cart'        => ViewCartInstance::class,
		'wishlist-item'    => WishlistItemInstance::class,
	);

	/** Whether the element is an instance of an ecommerce library asset. */
	public static function handles( array $element ): bool {
		$properties = $element['properties'] ?? array();

		return self::ELEMENT_NAME === ( $element['name'] ?? '' )
			&& 'ecommerce' === ( $properties['library'] ?? '' )
			&& ! empty( $properties['assetId'] );
	}

	public static function make( array $element ): EcomInstance {
		$asset_id = (string) ( $element['properties']['assetId'] ?? '' );
		$class    = self::INSTANCES[ $asset_id ] ?? EcomInstance::class;

		return new $class( $element );
	}
}

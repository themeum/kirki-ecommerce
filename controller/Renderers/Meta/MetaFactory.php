<?php
/** Picks the renderer of a kirki-ecom-meta element by its type. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MetaFactory {
	private const META = array(
		'category-title'  => CategoryTitleMeta::class,
		'product-title'   => ProductTitleMeta::class,
		'regular-price'   => RegularPriceMeta::class,
		'sale-price'      => SalePriceMeta::class,
		'cart-item-price' => CartItemPriceMeta::class,
		'cart-subtotal'   => CartSubtotalMeta::class,
		'cart-total'      => CartTotalMeta::class,
		'shipping-price'  => ShippingPriceMeta::class,
		'tax-price'       => TaxPriceMeta::class,
		'rating'          => RatingMeta::class,
		'rating-average'  => RatingAverageMeta::class,
		'rating-count'    => RatingCountMeta::class,
		'description'     => DescriptionMeta::class,
		'quantity-info'   => QuantityInfoMeta::class,
		'brand-title'     => BrandTitleMeta::class,
	);

	public static function make( array $element ): EcomMeta {
		$type  = (string) ( $element['properties']['type'] ?? '' );
		$class = self::META[ $type ] ?? EcomMeta::class;

		return new $class( $element );
	}
}

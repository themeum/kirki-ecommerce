<?php
/** Picks the renderer of a kirki-ecom-item element by its type. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemFactory {
	private const ITEMS = array(
		'product'       => ProductItem::class,
		'variant'       => VariantItem::class,
		'variant-color' => VariantColorItem::class,
		'variant-list'  => VariantListItem::class,
	);

	public static function make( array $element ): EcomItem {
		$type  = (string) ( $element['properties']['type'] ?? '' );
		$class = self::ITEMS[ $type ] ?? EcomItem::class;

		return new $class( $element );
	}
}

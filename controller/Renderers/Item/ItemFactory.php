<?php
/** Picks the renderer of a kirki-ecom-item element by its type. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemFactory {
	public const ELEMENT_NAME = 'kirki-ecom-item';

	private const ITEMS = array(
		'product'         => ProductItem::class,
		'product-image'   => ProductImageItem::class,
		'variant'         => VariantItem::class,
		'variant-color'   => VariantColorItem::class,
		'variant-list'    => VariantListItem::class,
		'filter'          => FilterItem::class,
		'filter-category' => FilterItem::class,
		'filter-brand'    => FilterItem::class,
		'filter-color'    => FilterItem::class,
		'filter-list'     => FilterItem::class,
		'category'        => FilterItem::class,
		'sort'            => FilterItem::class,
	);

	public static function make( array $element ): EcomItem {
		if ( ( $element['name'] ?? '' ) !== self::ELEMENT_NAME ) {
			return new EcomItem( $element );
		}

		$properties = $element['properties'] ?? array();
		$type       = (string) ( $properties['type'] ?? '' );

		// Elements with 'state' are internal state variants inside an asset template
		// (e.g. state: "default", "checked", "disabled"). They render as standard
		// EcomItem children so they don't trigger recursive template asset rendering.
		// A variant state reads the product attribute itself (VariantItem).
		if ( ! empty( $properties['state'] ) && 'variant' !== $type ) {
			return new EcomItem( $element );
		}

		$class = self::ITEMS[ $type ] ?? EcomItem::class;

		return new $class( $element );
	}
}

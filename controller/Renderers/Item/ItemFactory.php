<?php
/** Picks the renderer of a kirki-ecom-item element by its type. */
namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemFactory {
	public const ELEMENT_NAME = 'kirki-ecom-item';

	/**
	 * Two kinds of filter items, kept apart so an asset never renders itself again:
	 *
	 * - filter-category, filter-brand, filter-color, filter-list, filter-price, sort: the one item
	 *   per option that FilterItems builds. FilterItem renders the option's item asset for it.
	 * - category, brand, color, list, price, sort-option: the kirki-ecom-item elements inside those
	 *   assets (one per state). They are plain items with no filter logic, so any template
	 *   can reuse them (a category card, a brand list, ...). Give one its own class here when
	 *   it needs behavior, like ColorItem (sets the swatch color).
	 */
	private const ITEMS = array(
		'product'         => ProductItem::class,
		'cart'            => CartItem::class,
		'product-image'   => ProductImageItem::class,
		'variant'         => VariantItem::class,
		'variant-color'   => VariantColorItem::class,
		'variant-list'    => VariantListItem::class,
		'category'        => EcomItem::class,
		'brand'           => EcomItem::class,
		'color'           => ColorItem::class,
		'list'            => EcomItem::class,
		'price'           => EcomItem::class,
		'sort-option'     => EcomItem::class,
		'filter-category' => FilterItem::class,
		'filter-brand'    => FilterItem::class,
		'filter-color'    => FilterItem::class,
		'filter-list'     => FilterItem::class,
		'filter-price'    => FilterItem::class,
		'sort'            => FilterItem::class,
	);

	public static function make( array $element ): EcomItem {
		if ( ( $element['name'] ?? '' ) !== self::ELEMENT_NAME ) {
			return new EcomItem( $element );
		}

		$type  = (string) ( $element['properties']['type'] ?? '' );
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

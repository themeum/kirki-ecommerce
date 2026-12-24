<?php

/** Picks the renderer of a kirki-ecom-item element by its type. */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;

defined('ABSPATH') || exit;

class ItemFactory
{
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
    protected const ITEMS = [
        'product'         => ProductItem::class,
        'filter-apply-state' => FilterApplyStateItem::class,
        'action-state'    => ActionStateItem::class,
        'field-state'     => FieldStateItem::class,
        'cart'            => CartItem::class,
        'currency-option' => CurrencyOptionItem::class,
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
        'rating-option'   => RatingOptionItem::class,
        'filter-category' => FilterItem::class,
        'filter-brand'    => FilterItem::class,
        'filter-color'    => FilterItem::class,
        'filter-list'     => FilterItem::class,
        'filter-price'    => FilterItem::class,
        'filter-rating'   => FilterItem::class,
        'sort'            => FilterItem::class,
        'filter-chips'    => FilterItem::class,
    ];

    public static function make(array $element): EcomItem
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomItem($element);
        }

        $properties = $element['properties'] ?? [];
        $type       = (string) ($properties['type'] ?? '');

        $class = static::ITEMS[$type] ?? EcomItem::class;

        // A state child inside a filter item asset (state: "default", "checked", ...) must not
        // render that asset again (FilterItem), so it renders as a plain item. Other state items
        // keep their renderer, e.g. ColorItem paints the swatch, VariantItem reads the attribute.
        if (!empty($properties['state']) && FilterItem::class === $class) {
            return new EcomItem($element);
        }

        return new $class($element);
    }
}

<?php

/** Picks the renderer of a kirki-ecom-items element by its type. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;

defined('ABSPATH') || exit;

class ItemsFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-items';

    protected const ITEMS = [
        'variant-group'     => EcomItems::class,
        'variants'          => VariantsItems::class,
        'carts'             => EcomItems::class,
        'products'          => EcomItems::class,
        'wishlist'          => EcomItems::class,
        'product-images'    => ProductImagesItems::class,
        'review-images'     => EcomItems::class,
        'rating-star-group' => RatingStarGroupItems::class,
        'filter-category'   => FilterCategoryItems::class,
        'filter-brand'      => FilterBrandItems::class,
        'filter-color'      => FilterColorItems::class,
        'filter-list'       => FilterListItems::class,
        'filter-price'      => FilterPriceItems::class,
        'filter-rating'     => FilterRatingItems::class,
        'filter-children'   => FilterChildrenItems::class,
        'sort'              => SortItems::class,
        'filter-chips'      => FilterChipsItems::class,
        'gallery'           => GalleryItems::class,
    ];

    public static function make(array $element): EcomItems
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomItems($element);
        }

        $type  = (string) ($element['properties']['type'] ?? '');
        $class = static::ITEMS[$type] ?? EcomItems::class;

        return new $class($element);
    }
}

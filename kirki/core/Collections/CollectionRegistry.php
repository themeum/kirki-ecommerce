<?php

/** Collection sources the ecommerce module adds to Kirki (kirki_collection_sources). */

namespace Kirki\EcommerceElements\Collections;

defined('ABSPATH') || exit;

class CollectionRegistry
{
    /**
     * CollectionSource classes. WishlistCollection is not listed in the pickers: it is only
     * used inside the mini wishlist asset.
     */
    protected const SOURCES = [
        ProductCollection::class,
        StoreCollectionCollection::class,
        CategoryCollection::class,
        BrandCollection::class,
        WishlistCollection::class,
        ReviewCollection::class,
    ];

    /**
     * @param string[] $sources CollectionSource class names.
     * @return string[]
     */
    public function register($sources)
    {
        return array_merge($sources, static::SOURCES);
    }

    /**
     * The options of a sort, from the source that lists it in sorts() with an 'options' entry
     * (SortItems). Sort keys are unique across the sources (a review sort is review_sort).
     *
     * @param string $key Sort key, e.g. 'sort' or 'review_sort'.
     * @return array[]|null [['id' => 'newest', 'title' => 'Newest'], ...], null when no source lists the key.
     */
    public static function sort_options(string $key)
    {
        foreach (static::SOURCES as $class) {
            foreach ((new $class())->sorts() as $sort) {
                if ($key === (string) $sort['id'] && isset($sort['options'])) {
                    return $sort['options'];
                }
            }
        }

        return null;
    }
}

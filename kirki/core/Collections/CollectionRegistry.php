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
    ];

    /**
     * @param string[] $sources CollectionSource class names.
     * @return string[]
     */
    public function register($sources)
    {
        return array_merge($sources, static::SOURCES);
    }
}

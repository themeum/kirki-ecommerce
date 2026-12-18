<?php

/** Collection sources the ecommerce module adds to Kirki (kirki_collection_sources). */

namespace Kirki\EcommerceElements\Collections;

use Kirki\EcommerceElements\Resource\StoreCollectionResource;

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
     * Also one source per store collection ("gym collection - store collection"), read when Kirki
     * loads its sources, so a new store collection shows up without code.
     *
     * @param array $sources CollectionSource class names or objects.
     * @return array
     */
    public function register($sources)
    {
        $sources = array_merge($sources, static::SOURCES);

        if (StoreCollectionResource::is_available()) {
            foreach (StoreCollectionResource::all() as $store_collection) {
                $sources[] = new SingleStoreCollectionCollection($store_collection);
            }
        }

        return $sources;
    }
}

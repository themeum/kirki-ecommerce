<?php

/** Collection sources the ecommerce module adds to Kirki (kirki_collection_sources). */

namespace Kirki\EcommerceElements\Collections;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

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
     * The title of a filter, from the source that lists it in filters().
     *
     * @param string $key  URL key of the filter, see FilterItems::url_key().
     * @param string $type Wrapper type, e.g. 'filter-list': picks between two filters of one URL key.
     * @return string|null null when no source lists it.
     */
    public static function filter_title(string $key, string $type)
    {
        $title = null;

        foreach (static::SOURCES as $class) {
            foreach ((new $class())->filters() as $filter) {
                if ($key !== FilterItems::url_key((string) $filter['id'])) {
                    continue;
                }
                if ($type === $filter['type']) {
                    return (string) $filter['title'];
                }
                $title = $title ?? (string) $filter['title'];
            }
        }

        return $title;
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

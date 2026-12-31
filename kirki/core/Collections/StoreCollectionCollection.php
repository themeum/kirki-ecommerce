<?php

/** Kirki Ecommerce store collections collection source (Products > Collections in the store admin). */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Resource\StoreCollectionResource;

defined('ABSPATH') || exit;

/**
 * Items are the store's collections (title, description, image, ...). To show their products, drop a
 * Products collection inside the item and set its relation to Inherit (see ProductCollection::items()).
 */
class StoreCollectionCollection extends CollectionSource
{
    const ITEM_TYPE = 'kirki_ecommerce_store_collection';

    public function collection_type()
    {
        return 'kirki_ecommerce_store_collections';
    }

    public function item_type()
    {
        return self::ITEM_TYPE;
    }

    public function title()
    {
        return __('Store collections', 'kirki-ecommerce');
    }

    public function group()
    {
        return __('Ecommerce', 'kirki-ecommerce');
    }

    public function is_available()
    {
        return StoreCollectionResource::is_available();
    }

    public function fields()
    {
        return [
            ['id' => 'title', 'title' => __('Title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'description', 'title' => __('Description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'image', 'title' => __('Image', 'kirki-ecommerce'), 'type' => 'image'],
            ['id' => 'slug', 'title' => __('Slug', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'url', 'title' => __('Collection link', 'kirki-ecommerce'), 'type' => 'url', 'filter_type' => 'text'],
            ['id' => 'product_count', 'title' => __('Product count', 'kirki-ecommerce'), 'type' => 'number'],
            ['id' => 'seo_title', 'title' => __('SEO title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'seo_description', 'title' => __('SEO description', 'kirki-ecommerce'), 'type' => 'text'],
        ];
    }

    public function items(CollectionQuery $query)
    {
        return $this->items_with_offset(
            $query,
            function ($page, $limit) use ($query) {
                return StoreCollectionResource::paginate($query->search, $page, $limit);
            }
        );
    }

    /**
     * @param int|string $id     e.g. 12, or 'man' with $column 'slug' (page URL).
     * @param string     $column 'id' when not given.
     * @return array|null
     */
    public function find_item($id, $column = 'id')
    {
        return StoreCollectionResource::find('id' === $column ? (int) $id : (string) $id, $column);
    }
}

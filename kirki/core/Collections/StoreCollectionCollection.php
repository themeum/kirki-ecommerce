<?php

/** Kirki Ecommerce store collections collection source (Products > Collections in the store admin). */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Resource\StoreCollectionResource;

defined('ABSPATH') || exit;

/**
 * Items are the store's collections (title, description, image, ...). Their products are shown by
 * a Products collection nested in the item and set to Inherit: the insert panel drops both
 * (nested_collection_type()), and ProductCollection keeps only the products of the parent item.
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
            ['id' => 'product_count', 'title' => __('Product count', 'kirki-ecommerce'), 'type' => 'number'],
            ['id' => 'seo_title', 'title' => __('SEO title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'seo_description', 'title' => __('SEO description', 'kirki-ecommerce'), 'type' => 'text'],
        ];
    }

    public function nested_collection_type()
    {
        return (new ProductCollection())->collection_type();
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

    public function find_item($id)
    {
        return StoreCollectionResource::find((int) $id);
    }
}

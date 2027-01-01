<?php

/** Kirki Ecommerce categories collection source, used as a product filter. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Resource\CategoryResource;

defined('ABSPATH') || exit;

class CategoryCollection extends CollectionSource
{
    const ITEM_TYPE = 'kirki_ecommerce_category';

    public function collection_type()
    {
        return 'kirki_ecommerce_categories';
    }

    public function item_type()
    {
        return self::ITEM_TYPE;
    }

    public function title()
    {
        return __('Categories', 'kirki-ecommerce');
    }

    public function group()
    {
        return __('Ecommerce', 'kirki-ecommerce');
    }

    public function is_available()
    {
        return CategoryResource::is_available();
    }

    public function fields()
    {
        return [
            ['id' => 'title', 'title' => __('Name', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'slug', 'title' => __('Slug', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'url', 'title' => __('Category link', 'kirki-ecommerce'), 'type' => 'url', 'filter_type' => 'text'],
            ['id' => 'description', 'title' => __('Description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'image', 'title' => __('Image', 'kirki-ecommerce'), 'type' => 'image'],
            ['id' => 'count', 'title' => __('Product count', 'kirki-ecommerce'), 'type' => 'number'],
        ];
    }

    /**
     * Top-level categories, or the children of the parent category when the
     * collection is nested inside another categories collection.
     */
    public function items(CollectionQuery $query)
    {
        $parent_id = $query->parent_id && !$query->related ? (int) $query->parent_id : null;

        return $this->items_with_offset(
            $query,
            function ($page, $limit) use ($parent_id, $query) {
                return CategoryResource::paginate($parent_id, $query->search, $page, $limit);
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
        return CategoryResource::find('id' === $column ? (int) $id : (string) $id, $column);
    }
}

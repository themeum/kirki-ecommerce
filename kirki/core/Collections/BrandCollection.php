<?php

/** Kirki Ecommerce brands collection source, used as a product filter. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Resource\BrandResource;

defined('ABSPATH') || exit;

class BrandCollection extends CollectionSource
{
    public function collection_type()
    {
        return 'kirki_ecommerce_brands';
    }

    public function item_type()
    {
        return 'kirki_ecommerce_brand';
    }

    public function title()
    {
        return __('Brands', 'kirki-ecommerce');
    }

    public function group()
    {
        return __('Ecommerce', 'kirki-ecommerce');
    }

    public function is_available()
    {
        return BrandResource::is_available();
    }

    public function fields()
    {
        return [
            ['id' => 'title', 'title' => __('Name', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'slug', 'title' => __('Slug', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'description', 'title' => __('Description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'logo', 'title' => __('Logo', 'kirki-ecommerce'), 'type' => 'image'],
            ['id' => 'count', 'title' => __('Product count', 'kirki-ecommerce'), 'type' => 'number'],
        ];
    }

    public function items(CollectionQuery $query)
    {
        return $this->items_with_offset(
            $query,
            function ($page, $limit) use ($query) {
                return BrandResource::paginate($query->search, $page, $limit);
            }
        );
    }

    public function find_item($id)
    {
        return BrandResource::find((int) $id);
    }
}

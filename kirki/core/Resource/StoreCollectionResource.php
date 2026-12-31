<?php

/** Store collections (Products > Collections in the store admin), shaped for Kirki rendering. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Models\Collection as StoreCollectionModel;
use Kirki\EcommerceElements\TemplateInclude;

defined('ABSPATH') || exit;

/**
 * A store collection is a hand-picked set of products (kirki_ecommerce_collections table, products
 * in kirki_ecommerce_collection_product). Named "store collection" here to keep it apart from
 * Kirki's collection element.
 *
 * @phpstan-type StoreCollection array{
 *     id: int,
 *     title: string,
 *     slug: string,
 *     url: string,
 *     description: string,
 *     image: string,
 *     product_count: int,
 *     seo_title: string,
 *     seo_description: string
 * }
 */
class StoreCollectionResource
{
    /**
     * True when the ecommerce plugin and its collection model are loaded.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return defined('KIRKI_ECOMMERCE_VERSION') && class_exists(StoreCollectionModel::class);
    }

    /**
     * One page of active store collections, in the store's order.
     *
     * @param string $search Part of the title; '' for all.
     * @param int    $page   1-based page number.
     * @param int    $limit  Collections per page.
     * @return array{0: list<StoreCollection>, 1: int} The page's collections and the total of all pages.
     */
    public static function paginate(string $search, int $page, int $limit): array
    {
        $collections = StoreCollectionModel::with_count('products');

        if ('' !== $search) {
            $collections->where('title', 'like', '%' . $search . '%');
        }

        $result = $collections->order_by('ordering')->paginate($limit, $page)->to_array();

        return [array_map([static::class, 'to_array'], $result['results']), $result['total']];
    }

    /**
     * An active store collection, looked up by id, or by another column such as slug (page URL).
     *
     * @param int|string $value  e.g. 12, or 'man' with $column 'slug'.
     * @param string     $column Table column; 'id' when not given.
     * @return StoreCollection|null null when it does not exist or is not active.
     */
    public static function find($value, string $column = 'id'): ?array
    {
        if (empty($value) || !class_exists(StoreCollectionModel::class)) {
            return null;
        }

        $collection = StoreCollectionModel::with_count('products')->where($column, $value)->where('is_active', 1)->first();

        return $collection ? static::to_array($collection->to_array()) : null;
    }

    /**
     * @param array|\ArrayAccess $collection A row, or a model from paginate().
     * @return StoreCollection
     */
    protected static function to_array($collection): array
    {
        $banner_id = (int) $collection['banner'];

        return [
            'id'              => (int) $collection['id'],
            'title'           => wp_strip_all_tags((string) $collection['title']),
            'slug'            => (string) $collection['slug'],
            'url'             => TemplateInclude::item_url('kirki_ecommerce_store_collections', (string) $collection['slug']),
            'description'     => wp_strip_all_tags((string) $collection['description']),
            'image'           => $banner_id ? (string) wp_get_attachment_image_url($banner_id, 'large') : '',
            'product_count'   => (int) $collection['products_count'],
            'seo_title'       => wp_strip_all_tags((string) $collection['seo_title']),
            'seo_description' => wp_strip_all_tags((string) $collection['seo_description']),
        ];
    }
}

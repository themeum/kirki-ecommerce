<?php

/** Product categories from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Models\Category as CategoryModel;
use Kirki\EcommerceElements\TemplateInclude;

defined('ABSPATH') || exit;

/**
 * Active categories, in their store order (the category "ordering").
 *
 * @phpstan-type Category array{
 *     id: int,                        // e.g. 3
 *     parent_id: int,                 // 0 for a top-level category
 *     title: string,                  // e.g. 'Totes'
 *     slug: string,                   // e.g. 'totes'
 *     url: string,                    // page URL
 *     description: string,            // plain text
 *     image: string,                  // image URL; '' when none
 *     count: int,                     // the category's own products, not its subcategories'
 * }
 */
class CategoryResource
{
    /**
     * True when the ecommerce plugin and its Category model are loaded.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return defined('KIRKI_ECOMMERCE_VERSION') && class_exists(CategoryModel::class);
    }

    /**
     * One page of categories.
     *
     * @param int|null $parent_id Children of this category; null for the top-level categories.
     * @param string   $search    Part of the name; '' for all.
     * @param int      $page      1-based page number.
     * @param int      $limit     Categories per page.
     * @return array{0: list<Category>, 1: int} The page's categories and the total of all pages.
     */
    public static function paginate(?int $parent_id, string $search, int $page, int $limit): array
    {
        $categories = CategoryModel::with_count('products')->where('is_active', 1);

        if (null === $parent_id) {
            $categories->where_null('parent_id');
        } else {
            $categories->where('parent_id', $parent_id);
        }

        if ('' !== $search) {
            $categories->where('name', 'like', '%' . $search . '%');
        }

        $result = $categories->order_by('ordering')->paginate($limit, $page)->to_array();

        return [array_map([static::class, 'to_array'], $result['results']), $result['total']];
    }

    /**
     * Every active category. The category filter builds its tree from parent_id.
     *
     * @return list<Category> [] without the plugin.
     */
    public static function all(): array
    {
        if (!class_exists(CategoryModel::class)) {
            return [];
        }

        $rows = CategoryModel::with_count('products')->where('is_active', 1)->order_by('ordering')->get()->to_array();

        return array_map([static::class, 'to_array'], $rows);
    }

    /**
     * An active category, looked up by id, or by another column such as slug (page URL).
     *
     * @param int|string $value  e.g. 12, or 'man' with $column 'slug'.
     * @param string     $column Table column; 'id' when not given.
     * @return Category|null null when it does not exist or is not active.
     */
    public static function find($value, string $column = 'id'): ?array
    {
        if (empty($value) || !class_exists(CategoryModel::class)) {
            return null;
        }

        $category = CategoryModel::with_count('products')->where($column, $value)->where('is_active', 1)->first();

        return $category ? static::to_array($category->to_array()) : null;
    }

    /**
     * Active categories that have a published product of their own, for the editor's item selector of the Category
     * page. The shop's category filter does not use this: it builds its own tree from all().
     *
     * @param string $search Part of the path; '' for all.
     * @param int    $limit
     * @return list<array> Category rows with a 'path', e.g. 'Man / Jacket'.
     */
    public static function with_products(string $search, int $limit): array
    {
        $rows = CategoryModel::with_count('products')
            ->where('is_active', 1)
            ->where_has('products', fn($products) => $products->where('status', 'published'))
            ->order_by('ordering')
            ->get()
            ->to_array();

        $categories = array_column(array_map([static::class, 'to_array'], $rows), null, 'id');

        $items = [];
        foreach ($categories as $category) {
            $category['path'] = static::path($category, $categories);

            if ('' === $search || false !== stripos($category['path'], $search)) {
                $items[] = $category;
            }
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * The category's title after the titles of its parents, e.g. 'Man / Jacket'. Stops at a parent that is not in the list.
     *
     * @param array $category
     * @param array $categories Category id => category.
     * @return string
     */
    protected static function path(array $category, array $categories): string
    {
        $path = $category['title'];
        unset($categories[$category['id']]);

        while (isset($categories[$category['parent_id']])) {
            $category = $categories[$category['parent_id']];
            $path     = $category['title'] . ' / ' . $path;

            // Use each parent once, so two categories that are each other's parent do not loop forever.
            unset($categories[$category['id']]);
        }

        return $path;
    }

    /**
     * @param array|\ArrayAccess $category A row, or a model from paginate().
     * @return Category
     */
    protected static function to_array($category): array
    {
        $image_id = (int) $category['image'];

        return [
            'id'          => (int) $category['id'],
            'parent_id'   => (int) $category['parent_id'],
            'title'       => wp_strip_all_tags((string) $category['name']),
            'slug'        => (string) $category['slug'],
            'url'         => TemplateInclude::item_url('kirki_ecommerce_categories', (string) $category['slug']),
            'description' => wp_strip_all_tags((string) $category['description']),
            'image'       => $image_id ? (string) wp_get_attachment_image_url($image_id, 'large') : '',
            'count'       => (int) $category['products_count'],
        ];
    }
}

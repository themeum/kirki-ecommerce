<?php

/** Product brands from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\DTO\ListFilterDTO;
use Kirki\Ecommerce\App\Models\Brand as BrandModel;
use Kirki\Ecommerce\App\Services\BrandService;
use Kirki\EcommerceElements\TemplateInclude;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * Active brands, by name.
 *
 * @phpstan-type Brand array{
 *     id: int,                        // e.g. 1
 *     title: string,                  // e.g. 'Acme'
 *     slug: string,                   // e.g. 'acme'
 *     url: string,                    // page URL
 *     description: string,            // plain text
 *     logo: string,                   // logo URL; '' when none
 *     count: int,                     // the brand's products
 * }
 */
class BrandResource
{
    /**
     * True when the ecommerce plugin and its BrandService are loaded.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return defined('KIRKI_ECOMMERCE_VERSION') && class_exists(BrandService::class);
    }

    /**
     * One page of brands.
     *
     * @param string $search Part of the name; '' for all.
     * @param int    $page   1-based page number.
     * @param int    $limit  Brands per page.
     * @return array{0: list<Brand>, 1: int} The page's brands and the total of all pages.
     */
    public static function paginate(string $search, int $page, int $limit): array
    {
        $filters = static::filters(
            [
                'search' => '' !== $search ? $search : null,
                'page'   => $page,
                'limit'  => $limit,
            ]
        );
        $result  = app(BrandService::class)->paginated($filters);

        // ponytail: inactive brands are dropped after paging (BrandService has no active filter), so a page
        // can be short and the total counts them. Add an active filter to BrandService if stores use it.
        return [static::active_arrays($result->items()), $result->total()];
    }

    /**
     * Every active brand, for the brand filter.
     *
     * @return list<Brand> [] without the plugin.
     */
    public static function all(): array
    {
        if (!class_exists(BrandService::class)) {
            return [];
        }

        return static::active_arrays(app(BrandService::class)->all(static::filters([]))->all());
    }

    /**
     * An active brand, looked up by id, or by another column such as slug (page URL).
     *
     * @param int|string $value  e.g. 12, or 'man' with $column 'slug'.
     * @param string     $column Table column; 'id' when not given.
     * @return Brand|null null when it does not exist or is not active.
     */
    public static function find($value, string $column = 'id'): ?array
    {
        if (empty($value) || !class_exists(BrandModel::class)) {
            return null;
        }

        $brand = BrandModel::with_count('products')->where($column, $value)->where('is_active', 1)->first();

        return $brand ? static::to_array($brand->to_array()) : null;
    }

    /**
     * BrandService list filters, sorted by name.
     *
     * @param array $filters ListFilterDTO fields.
     * @return ListFilterDTO
     */
    protected static function filters(array $filters): ListFilterDTO
    {
        return ListFilterDTO::from_array(
            array_merge(
                [
                    'sort_by'    => 'name',
                    'sort_order' => 'asc',
                ],
                $filters
            )
        );
    }

    /**
     * The active brands of a model list, as arrays.
     *
     * @param iterable $brands Brand models.
     * @return list<Brand>
     */
    protected static function active_arrays($brands): array
    {
        $arrays = [];
        foreach ($brands as $brand) {
            if (!empty($brand['is_active'])) {
                $arrays[] = static::to_array($brand);
            }
        }

        return $arrays;
    }

    /**
     * @param array|\ArrayAccess $brand A row, or a model from paginate().
     * @return Brand
     */
    protected static function to_array($brand): array
    {
        $logo_id = (int) $brand['logo'];

        return [
            'id'          => (int) $brand['id'],
            'title'       => wp_strip_all_tags((string) $brand['name']),
            'slug'        => (string) $brand['slug'],
            'url'         => TemplateInclude::item_url('kirki_ecommerce_brands', (string) $brand['slug']),
            'description' => wp_strip_all_tags((string) $brand['description']),
            'logo'        => $logo_id ? (string) wp_get_attachment_image_url($logo_id, 'large') : '',
            'count'       => (int) $brand['products_count'],
        ];
    }
}

<?php

/** Kirki Ecommerce products collection source. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\Ecommerce\App\Constants\Product\AvailabilityStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\EcommerceElements\Resource\AttributeResource;
use Kirki\EcommerceElements\Resource\CategoryResource;
use Kirki\EcommerceElements\Resource\ProductResource;

defined('ABSPATH') || exit;

class ProductCollection extends CollectionSource
{
    public function collection_type()
    {
        return 'kirki_ecommerce_products';
    }

    public function item_type()
    {
        return 'kirki_ecommerce_product';
    }

    public function title()
    {
        return __('Products', 'kirki-ecommerce');
    }

    public function group()
    {
        return __('Ecommerce', 'kirki-ecommerce');
    }

    public function is_available()
    {
        return ProductResource::is_available();
    }

    public function fields()
    {
        return [
            ['id' => 'image', 'title' => __('Image', 'kirki-ecommerce'), 'type' => 'image'],
            ['id' => 'title', 'title' => __('Title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'ribbon', 'title' => __('Ribbon', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'ribbon_color', 'title' => __('Ribbon color', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'description', 'title' => __('Description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'short_description', 'title' => __('Short description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'category_title', 'title' => __('Category', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'list'],
            ['id' => 'review_count', 'title' => __('Review count', 'kirki-ecommerce'), 'type' => 'number'],
            ['id' => 'rating_average', 'title' => __('Average rating', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'slug', 'title' => __('Slug', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'url', 'title' => __('Product link', 'kirki-ecommerce'), 'type' => 'url', 'filter_type' => 'text'],
            ['id' => 'sku', 'title' => __('SKU', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'display_price', 'title' => __('Price', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'display_price_amount', 'title' => __('Price amount', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'currency_symbol', 'title' => __('Currency symbol', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'display_sale_price', 'title' => __('Sale price', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'display_sale_price_amount', 'title' => __('Sale price amount', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'base_price', 'title' => __('Base price', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'base_sale_price', 'title' => __('Base sale price', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'number'],
            ['id' => 'currency', 'title' => __('Currency', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'inventory', 'title' => __('Inventory', 'kirki-ecommerce'), 'type' => 'number'],
            ['id' => 'availability_label', 'title' => __('Availability', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'availability_status', 'title' => __('Availability status', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'status', 'title' => __('Status', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'created_at', 'title' => __('Created at', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'date'],
            ['id' => 'updated_at', 'title' => __('Updated at', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'date'],
            // The product's SEO from the plugin (ProductResource::seo()), for the product details template's SEO settings.
            ['id' => 'seo_title', 'title' => __('SEO title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'seo_description', 'title' => __('SEO description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'seo_keywords', 'title' => __('SEO keywords', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'og_title', 'title' => __('Open Graph title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'og_description', 'title' => __('Open Graph description', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'og_image', 'title' => __('Open Graph image', 'kirki-ecommerce'), 'type' => 'image'],
        ];
    }

    /**
     * Prices and the average rating are filtered by their number, categories by the ids of all the product's categories.
     */
    public function filter_value(array $item, $field_id)
    {
        if ('category_title' === $field_id) {
            return $item['category_ids'] ?? [];
        }

        return $item['number_values'][$field_id] ?? $this->field_value($item, $field_id);
    }

    public function field_options()
    {
        $availability_options = [];
        foreach (AvailabilityStatus::get_list() as $status => $label) {
            $availability_options[] = ['value' => $status, 'title' => $label];
        }

        $category_options = [];
        foreach (CategoryResource::all() as $category) {
            $category_options[] = ['value' => (string) $category['id'], 'title' => $category['title']];
        }

        return [
            'availability_status' => $availability_options,
            'category_title'      => $category_options,
            'status'              => [
                ['value' => ProductStatus::PUBLISHED, 'title' => __('Published', 'kirki-ecommerce')],
                ['value' => ProductStatus::DRAFT, 'title' => __('Draft', 'kirki-ecommerce')],
                ['value' => ProductStatus::SCHEDULED, 'title' => __('Scheduled', 'kirki-ecommerce')],
            ],
        ];
    }

    /**
     * One entry per filter wrapper. Attributes become a color swatch filter (type 'color')
     * or a checkbox list; the id is the attribute slug, e.g. ?filter[material]=7,8.
     */
    public function filters()
    {
        $filters = [
            $this->filter_option('category', __('Category', 'kirki-ecommerce'), 'filter-category'),
            $this->filter_option('brand', __('Brand', 'kirki-ecommerce'), 'filter-brand'),
            $this->filter_option('price', __('Price', 'kirki-ecommerce'), 'filter-price'),
        ];

        // Attributes used by a published product come first. A wrapper without a key (shop page
        // template / prebuilt) takes the first filter of its type, so it gets one with options.
        $used       = array_flip(AttributeResource::used_ids());
        $attributes = AttributeResource::all();
        usort(
            $attributes,
            function ($a, $b) use ($used) {
                return isset($used[$b['id']]) <=> isset($used[$a['id']]);
            }
        );

        foreach ($attributes as $attribute) {
            $type      = 'color' === $attribute['type'] ? 'filter-color' : 'filter-list';
            $filters[] = $this->filter_option($attribute['slug'], $attribute['name'], $type);
        }

        $filters[] = $this->filter_option('stock', __('Stock', 'kirki-ecommerce'), 'filter-list');

        return $filters;
    }

    public function sorts()
    {
        return [$this->filter_option('sort', __('Sort', 'kirki-ecommerce'), 'sort')];
    }

    /**
     * Sort values of the sort wrapper (?filter[sort]=low_to_high) => product list sorting.
     */
    public const SORTS = [
        'newest'      => ['created_at', 'desc'],
        'oldest'      => ['created_at', 'asc'],
        'low_to_high' => ['low_to_high', 'asc'],
        'high_to_low' => ['high_to_low', 'desc'],
        'title'       => ['title', 'asc'],
    ];

    /**
     * @param string $id    Filter key, also its URL key.
     * @param string $title
     * @param string $type  Wrapper type; its insert preset is assets/presets/templates/collection-filters/<type>.json (registered in assets/presets/index.json as collection-<type>).
     * @return array
     */
    protected function filter_option($id, $title, $type)
    {
        return [
            'id'     => $id,
            'title'  => $title,
            'type'   => $type,
            'preset' => KIRKI_ECOM_ELEMENTS_URL . 'assets/presets/templates/collection-filters/' . $type . '.json',
        ];
    }

    /**
     * Filters on stored product columns and inventory run in the product query.
     * Kirki checks the others (formatted prices, dates, SEO, ...) in PHP.
     */
    public function editor_filters_applied_by_source(array $editor_filters)
    {
        return ProductFieldFilterQuery::supported_filters($editor_filters);
    }

    public function items(CollectionQuery $query)
    {
        $related = $this->related_filters($query);

        // A product without categories has no related products.
        if (false === $related) {
            return new CollectionResult([], 0);
        }

        // Related products leave out the product they are shown on.
        $exclude_id = $related ? (int) $query->parent_id : 0;

        return $this->items_with_offset(
            $query,
            function ($page, $limit) use ($exclude_id, $query, $related) {
                $filters = array_merge(
                    [
                        'status'     => 'published',
                        'search'     => $query->search,
                        'page'       => $page,
                        'limit'      => $limit,
                        'sort_by'    => $query->sort_by,
                        'sort_order' => $query->sort_order,
                    ],
                    $this->visitor_filters($query)
                );

                // Related products: keep only the picked categories the product also has.
                if ($related) {
                    $categories = $related['category_ids'];
                    if (isset($filters['category_ids'])) {
                        $categories = array_values(array_intersect($filters['category_ids'], $categories));
                    }
                    if (!$categories) {
                        return [[], 0];
                    }
                    $filters['category_ids'] = $categories;
                }

                // Nested (Inherit) in a store collection's item: only that collection's products.
                if (StoreCollectionCollection::ITEM_TYPE === $query->parent_type && $query->parent_id) {
                    $filters['collection_id'] = (int) $query->parent_id;
                }

                // Nested (Inherit) in a category page: only that category's own products.
                if (CategoryCollection::ITEM_TYPE === $query->parent_type && $query->parent_id) {
                    $categories = [(int) $query->parent_id];
                    if (isset($filters['category_ids'])) {
                        $categories = array_values(array_intersect($filters['category_ids'], $categories));
                    }
                    if (!$categories) {
                        return [[], 0];
                    }
                    $filters['category_ids'] = $categories;
                }

                // Nested (Inherit) in a brand page: only that brand's products.
                if (BrandCollection::ITEM_TYPE === $query->parent_type && $query->parent_id) {
                    $brands = [(int) $query->parent_id];
                    if (isset($filters['brand_ids'])) {
                        $brands = array_values(array_intersect($filters['brand_ids'], $brands));
                    }
                    if (!$brands) {
                        return [[], 0];
                    }
                    $filters['brand_ids'] = $brands;
                }

                // Storefront collection items receive the formatted prices from these product rows.
                $editor_filters = $this->editor_filters_applied_by_source($query->editor_filters);

                return ProductResource::paginate($filters, $exclude_id, $editor_filters);
            }
        );
    }

    /**
     * Number of published products the picked filters leave, e.g. for "Show 24 results".
     *
     * @param array  $filters Picked values, key => ids: ['color' => ['2'], 'price' => ['10-50']].
     * @param string $search  The search of the page (?q=).
     * @return int
     */
    public function count(array $filters, string $search = ''): int
    {
        // Called directly (result count, /filters/count), not through the registered sources.
        if (!$this->is_available()) {
            return 0;
        }

        $query = CollectionQuery::from_args(
            [
                'item_per_page'    => 1,
                'q'                => $search,
                'external_filters' => $filters,
            ]
        );

        return $this->items($query)->total;
    }

    /**
     * Related products: a collection with relation "Yes" or "Inherit" inside a product (the product
     * details page, or a product collection item) lists the products that share a category with it.
     * The editor sends no parent type, so there the collection shows any products as a preview.
     *
     * @param CollectionQuery $query
     * @return array|false Product list filters (empty when not related), false when the product has no category.
     */
    protected function related_filters(CollectionQuery $query)
    {
        if ($this->item_type() !== $query->parent_type || !$query->parent_id) {
            return [];
        }

        $category_ids = ProductResource::category_ids((int) $query->parent_id);
        if (!$category_ids) {
            return false;
        }

        return ['category_ids' => $category_ids];
    }

    /**
     * One published product, by id, or by another column such as slug (product details page URL).
     *
     * @param int|string $id     e.g. 12, or 'cotton-tote' with $column 'slug'.
     * @param string     $column 'id' when not given.
     * @return array|null
     */
    public function find_item($id, $column = 'id')
    {
        // The editor looks up the row by product ID and uses the same price fields as the listing.
        return ProductResource::find('id' === $column ? (int) $id : (string) $id, $column);
    }

    /**
     * Values picked in the filter and sort wrappers => product list filters.
     *
     * @param CollectionQuery $query
     * @return array e.g. ['category_ids' => [3], 'min_price' => 10.0, 'sort_by' => 'title']
     */
    protected function visitor_filters(CollectionQuery $query)
    {
        $selected = $query->visitor_filters;
        $filters  = [];

        if (!empty($selected['category'])) {
            $filters['category_ids'] = array_map('intval', $selected['category']);
        }

        if (!empty($selected['brand'])) {
            $filters['brand_ids'] = array_map('intval', $selected['brand']);
        }

        // ponytail: values of different attributes are OR-ed (any picked value matches).
        $attribute_value_ids = [];
        foreach (AttributeResource::all() as $attribute) {
            if (!empty($selected[$attribute['slug']])) {
                $attribute_value_ids = array_merge($attribute_value_ids, array_map('intval', $selected[$attribute['slug']]));
            }
        }
        if ($attribute_value_ids) {
            $filters['attribute_value_ids'] = $attribute_value_ids;
        }

        // Both stock options picked is the same as none.
        if (!empty($selected['stock']) && 1 === count($selected['stock'])) {
            $filters['availability_status'] = (string) $selected['stock'][0];
        }

        // ?filter[price]=10-50 is in the slider's display currency. ProductService queries base prices.
        if (!empty($selected['price'])) {
            $range = ProductResource::base_price_range(array_map('floatval', explode('-', (string) $selected['price'][0], 2)));
            if (!empty($range[0])) {
                $filters['min_price'] = $range[0];
            }
            if (!empty($range[1])) {
                $filters['max_price'] = $range[1];
            }
        }

        $sort = (string) ($selected['sort'][0] ?? '');
        if (isset(static::SORTS[$sort])) {
            $filters['sort_by']    = static::SORTS[$sort][0];
            $filters['sort_order'] = static::SORTS[$sort][1];
        }

        return $filters;
    }
}

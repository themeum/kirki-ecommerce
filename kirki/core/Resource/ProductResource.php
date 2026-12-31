<?php

/** Products from the kirki-ecommerce plugin, shaped for Kirki rendering. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Product as ProductModel;
use Kirki\Ecommerce\App\Resources\Product\ProductListWithVariantsResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Supports\Currency;
use Kirki\Ecommerce\App\Supports\ProductSeo;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\EcommerceElements\Collections\ProductFieldFilterQuery;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * The only place that reads products from the ecommerce plugin. Every product the renderers get
 * (render option kirki_ecommerce_product, product collection items) is a Product.
 * Text fields have their tags stripped.
 *
 * @phpstan-type Image array{
 *     id: int,        // attachment id, e.g. 7161
 *     url: string,    // large size URL
 *     thumb: string,  // medium size URL, the large one when there is none
 *     alt: string,
 * }
 *
 * @phpstan-type AttributeValue array{
 *     id: int,        // e.g. 5
 *     value: string,  // e.g. 'Red'
 *     color?: string, // e.g. '#FF0000', color attributes only
 * }
 *
 * @phpstan-type ProductAttribute array{
 *     id: int,
 *     name: string,                   // e.g. 'Color'
 *     type: string,                   // 'color' or a list type, e.g. 'select'
 *     selected_value_id: int|null,    // the value the default variant has
 *     values: list<AttributeValue>,
 * }
 *
 * @phpstan-type Variant array{
 *     id: int,
 *     attribute_values: list<int>,    // attribute value ids, e.g. [5, 9]
 *     availability_status: string,    // 'in_stock' | 'low_stock' | 'out_of_stock'
 *     track_inventory: bool,
 *     allow_back_order: bool,
 *     in_stock: bool,
 *     available_quantity: int,
 *     media: Image|null,              // the variant's own image
 * }
 *
 * @phpstan-type Product array{
 *     id: int,
 *     title: string,                  // e.g. 'Cotton Tote'
 *     slug: string,                   // e.g. 'cotton-tote'
 *     url: string,                    // product page URL
 *     image: string,                  // featured image URL
 *     sku: string,
 *     inventory: string,              // e.g. '78'
 *     status: string,                 // 'published'
 *     availability_status: string,    // 'in_stock' | 'low_stock' | 'out_of_stock'
 *     availability_label: string,     // e.g. '78 In Stock'
 *     created_at: string,             // DATE_ATOM, e.g. '2026-11-12T08:01:17+00:00'
 *     updated_at: string,             // DATE_ATOM
 *     base_price: string,             // formatted with the currency, e.g. '৳24.00'; '' when none
 *     display_price: string,          // formatted, in the display currency
 *     display_price_amount: string,   // display_price without its symbol, e.g. '24.00'
 *     base_sale_price: string,        // formatted; '' when not on sale
 *     display_sale_price_amount: string, // display_sale_price without its symbol; '' when not on sale
 *     display_sale_price: string,     // formatted; '' when not on sale
 *     currency: string,               // code of the display_* prices, e.g. 'BDT' (CurrencyMeta)
 *     currency_symbol: string,        // symbol of the display_* prices, e.g. '৳' (CurrencyMeta)
 *     ribbon: string,                 // e.g. 'New Arrival'
 *     ribbon_color: string,           // e.g. '#1F2937'
 *     description: string,            // plain text
 *     short_description: string,      // plain text
 *     seo_title: string,              // product editor > SEO, else the title
 *     seo_description: string,        // else the short description (ProductSeo::resolve())
 *     seo_keywords: string,           // comma separated, e.g. 'tote, cotton'
 *     og_title: string,               // else the title
 *     og_description: string,         // else the short description
 *     og_image: string,               // URL; else the featured image
 *     category_title: string,         // the first category's name
 *     category_ids: list<int>,        // all its categories, for collection field filters
 *     number_values: array<string, float|string>, // the numbers behind the formatted price and rating fields; '' when none
 *     review_count: int,              // approved reviews; 0 when reviews are off
 *     rating_average: string,         // one decimal, e.g. '4.2'; '' without reviews
 *     media: list<Image>,             // gallery images
 *     attributes: list<ProductAttribute>,
 *     variants: list<Variant>,
 *     selected_variant_id: int,       // the default variant, else the first; 0 without variants
 *     selected_variant_status: string, // its availability_status
 *     default_variant_id: int,        // add to cart / wishlist use it until the variant picker picks another
 * }
 *
 * @phpstan-type ProductFilters array{
 *     status?: string,                // 'published'
 *     search?: string,
 *     page?: int,
 *     limit?: int,
 *     sort_by?: string,               // e.g. 'created_at', 'title', 'low_to_high'
 *     sort_order?: string,            // 'asc' | 'desc'
 *     category_ids?: list<int>,
 *     brand_ids?: list<int>,
 *     attribute_value_ids?: list<int>,
 *     availability_status?: string,
 *     min_price?: float,
 *     max_price?: float,
 * }
 */
class ProductResource
{
    /** Relations find() loads, the same ProductService::find() loads. */
    protected const RELATIONS = ['brand', 'categories', 'tags', 'collections', 'attributes', 'attribute_values', 'variants.attribute_values', 'media'];

    /**
     * True when the ecommerce plugin and the product classes used here are loaded.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return defined('KIRKI_ECOMMERCE_VERSION')
            && class_exists(ProductService::class)
            && class_exists(ProductListFilterDTO::class)
            && class_exists(ProductListWithVariantsResource::class);
    }

    /**
     * One page of products.
     *
     * @param ProductFilters $filters    ProductListFilterDTO fields.
     * @param int            $exclude_id A product left out of the list (related products hide the one they are shown on).
     * @param array          $editor_filters Kirki collection field filters ProductFieldFilterQuery can run in SQL.
     * @return array{0: list<Product>, 1: int} The page's products and the total of all pages.
     */
    public static function paginate(array $filters, int $exclude_id = 0, array $editor_filters = []): array
    {
        $needs_extra_rules = $exclude_id || $editor_filters;
        $service   = $needs_extra_rules
            ? static::service_with_extra_rules($exclude_id, $editor_filters)
            : app(ProductService::class);
        $paginator = $service->paginate_with_variants(ProductListFilterDTO::from_array($filters));
        $rows      = ProductListWithVariantsResource::paginated($paginator);
        $models    = $paginator->items()->all();

        $products = [];
        foreach ($rows['results'] as $index => $row) {
            $products[] = static::to_array($row, $models[$index] ?? null);
        }

        return [$products, $rows['total']];
    }

    /**
     * Number of products matching the filters.
     *
     * @param ProductFilters $filters ProductListFilterDTO fields.
     * @return int
     */
    public static function count(array $filters): int
    {
        $page = app(ProductService::class)->paginated(
            ProductListFilterDTO::from_array(array_merge($filters, ['limit' => 1]))
        )->to_array();

        return (int) ($page['total'] ?? 0);
    }

    /**
     * A published product, looked up by id, or by another column such as slug (product details page URL).
     *
     * @param int|string $value  e.g. 12, or 'cotton-tote' with $column 'slug'.
     * @param string     $column Product table column; 'id' when not given.
     * @return Product|null null when it does not exist or is not published.
     */
    public static function find($value, string $column = 'id'): ?array
    {
        if (empty($value) || !class_exists(ProductModel::class)) {
            return null;
        }

        $product = ProductModel::with(static::RELATIONS)->where($column, $value)->first();
        if (!$product || 'published' !== $product->status) {
            return null;
        }

        return static::to_array(ProductListWithVariantsResource::make($product), $product);
    }

    /**
     * Category ids of a product.
     *
     * @param int $id
     * @return list<int>|null null when the product does not exist.
     */
    public static function category_ids(int $id): ?array
    {
        $product = ProductModel::with('categories')->find($id);
        if (!$product) {
            return null;
        }

        return array_map('intval', $product->categories->pluck('id')->all());
    }

    /**
     * Lowest and highest published variant prices in the visitor's display currency. Cached per request.
     * ProductService loads the products with their variants; Money converts the stored minor-unit prices.
     * VariantResource is not used: it needs each variant's product loaded and only adds work here.
     * VariantService::all() is not used: its list query raises a strtolower(null) deprecation.
     * ponytail: loads every published product; add a min/max query to the plugin for big stores.
     *
     * @return array{0: int, 1: int} [ min, max ], [0, 0] without products.
     */
    public static function price_bounds(): array
    {
        static $bounds = null;

        if (null === $bounds) {
            $bounds = [0, 0];

            if (class_exists(ProductService::class)) {
                $products = app(ProductService::class)->all(ProductListFilterDTO::from_array(['status' => 'published']));

                $prices = [];
                foreach ($products as $product) {
                    foreach ($product->variants->all() as $variant) {
                        $prices[] = $variant->base_price;
                    }
                }

                if ($prices) {
                    $display = Money::resolve_display_currency();
                    $bounds  = [
                        (int) floor(Money::prepare_amount_from_minor(min($prices), null, $display)),
                        (int) ceil(Money::prepare_amount_from_minor(max($prices), null, $display)),
                    ];
                }
            }
        }

        return $bounds;
    }

    /** Convert selected display-currency bounds to the base units ProductService queries. */
    public static function base_price_range(array $range): array
    {
        $display = Money::resolve_display_currency();
        if (Money::get_base_currency() === $display) {
            return $range;
        }

        // Reverse the base-to-display rate used by Money::prepare_amount_from_minor().
        $rate = Currency::exchange_rate($display);
        return array_map(static function (float $amount) use ($rate): float {
            return $amount / $rate;
        }, $range);
    }

    /**
     * The product service with extra rules in its list query: leave one product out, and apply
     * Kirki collection field filters. Doing both in SQL keeps every page and the total exact.
     * ProductListFilterDTO has neither, so the subclass adds the conditions.
     *
     * @param int   $excluded_product_id 0 to keep every product.
     * @param array $editor_filters       Kirki collection field filters, [] for none.
     * @return ProductService
     */
    protected static function service_with_extra_rules(int $excluded_product_id, array $editor_filters): ProductService
    {
        return new class ($excluded_product_id, $editor_filters) extends ProductService {
            protected $excluded_product_id;
            protected $editor_filters;

            public function __construct($excluded_product_id, $editor_filters)
            {
                $this->excluded_product_id = $excluded_product_id;
                $this->editor_filters       = $editor_filters;
            }

            protected function apply_filters(QueryBuilder $query, ProductListFilterDTO $filters)
            {
                $query = parent::apply_filters($query, $filters);

                if ($this->excluded_product_id) {
                    $query->where_not('id', $this->excluded_product_id);
                }

                return ProductFieldFilterQuery::apply($query, $this->editor_filters);
            }
        };
    }

    /**
     * A ProductListWithVariantsResource row as a Product.
     *
     * @param array|\ArrayAccess $product A ProductListWithVariantsResource row.
     * @param ProductModel|null  $model   The product model with its attributes, categories and media loaded.
     * @return Product
     */
    protected static function to_array($product, $model = null): array
    {
        $item = ['id' => (int) $product['id']];
        $item['ribbon']       = $model ? (string) ($model->ribbon ?? '') : '';
        $item['ribbon_color'] = $model ? (string) ($model->ribbon_color ?? '') : '';

        foreach (['title', 'slug', 'image', 'sku', 'inventory', 'availability_status', 'availability_label', 'status', 'created_at', 'updated_at'] as $field) {
            $item[$field] = static::plain_value($product[$field] ?? '');
        }
        $item['url'] = Url::get_product_url($item['slug']);

        // Prices are shown formatted with the currency, as the storefront does. The plugin resource
        // converts the display_* prices to the visitor's currency (the kecom_currency cookie).
        foreach (['base_price', 'display_price', 'base_sale_price', 'display_sale_price'] as $field) {
            $money          = $product[$field . '_money_object'] ?? null;
            $item[$field] = $money ? static::plain_value($money->display ?? '') : '';
        }
        $currency                          = $product['display_price_money_object']->currency ?? null;
        $item['currency']                  = static::plain_value($currency->code ?? '');
        $item['currency_symbol']           = static::plain_value($currency->symbol ?? '');
        $item['display_price_amount']      = static::price_amount($item['display_price'], $item['currency_symbol']);
        $item['display_sale_price_amount'] = static::price_amount($item['display_sale_price'], $item['currency_symbol']);

        // ponytail: one summary query per product; paginate_with_variants() cannot load the rating aggregates
        // that ProductService::paginated($filters, true) loads. Add them there if product pages get slow.
        $summary                = ReviewResource::summary($item['id']);
        $item['review_count']   = $summary['count'];
        $item['rating_average'] = null === $summary['average'] ? '' : number_format_i18n($summary['average'], 1);

        $item['description'] = $model ? wp_strip_all_tags((string) $model->description) : '';
        $item['short_description'] = $model ? wp_strip_all_tags((string) $model->short_description) : '';
        $item                = array_merge($item, static::seo($item, $model));
        // The product list and find() load the categories with the product.
        $item['category_title'] = $model ? wp_strip_all_tags((string) ($model->categories->first()->name ?? '')) : '';
        $item['category_ids']   = $model ? array_map('intval', $model->categories->pluck('id')->all()) : [];
        $item['number_values']  = [
            // Rounded like the shown rating, so "equals 4.2" matches a product showing 4.2.
            'rating_average'            => null === $summary['average'] ? '' : round($summary['average'], 1),
            'base_price'                => $product['base_price'] ?? '',
            'base_sale_price'           => $product['base_sale_price'] ?? '',
            'display_price'             => $product['display_price'] ?? '',
            'display_price_amount'      => $product['display_price'] ?? '',
            'display_sale_price'        => $product['display_sale_price'] ?? '',
            'display_sale_price_amount' => $product['display_sale_price'] ?? '',
        ];
        $item['media']          = [];
        if ($model && $model->media) {
            foreach ($model->media->all() as $media) {
                $image = static::image((int) ($media->ID ?? $media->id ?? 0));
                if ($image) {
                    $item['media'][] = $image;
                }
            }
        }
        $item['attributes'] = $model ? static::selector_attributes($product['attributes'] ?? [], $product['variants'] ?? [], $model) : [];
        $item['variants']   = [];
        foreach ($product['variants'] ?? [] as $variant) {
            $item['variants'][] = [
                'id'                  => (int) ($variant['id'] ?? 0),
                'attribute_values'    => array_map('intval', $variant['attribute_values'] ?? []),
                'availability_status' => (string) ($variant['availability_status'] ?? ''),
                'track_inventory'     => (bool) ($variant['track_inventory'] ?? false),
                'allow_back_order'    => (bool) ($variant['allow_back_order'] ?? false),
                'in_stock'            => (bool) ($variant['in_stock'] ?? false),
                'available_quantity'  => (int) ($variant['available_quantity'] ?? 0),
                'media'               => static::image((int) ($variant['media']['id'] ?? 0)),
            ];
            if (!empty($variant['is_default'])) {
                $item['selected_variant_id']     = (int) ($variant['id'] ?? 0);
                $item['selected_variant_status'] = (string) ($variant['availability_status'] ?? '');
            }
        }
        if (!isset($item['selected_variant_status'])) {
            $item['selected_variant_id']     = $item['variants'][0]['id'] ?? 0;
            $item['selected_variant_status'] = $item['variants'][0]['availability_status'] ?? $item['availability_status'];
        }

        $item['default_variant_id'] = (int) $item['selected_variant_id'];

        return $item;
    }

    /**
     * The product's SEO values as the plugin saves them (product editor > SEO), with the plugin's own
     * fallbacks (ProductSeo::resolve()): an empty description uses the short description, an empty Open
     * Graph title the product's title, an empty Open Graph image the featured image. An empty SEO title
     * uses the product's title, like the plugin's ReplaceSiteTitle.
     *
     * @param array             $item  The product so far (title, image).
     * @param ProductModel|null $model
     * @return array{seo_title: string, seo_description: string, seo_keywords: string, og_title: string, og_description: string, og_image: string}
     */
    protected static function seo(array $item, $model): array
    {
        $seo = [
            'seo_title'       => $item['title'] ?? '',
            'seo_description' => '',
            'seo_keywords'    => '',
            'og_title'        => $item['title'] ?? '',
            'og_description'  => '',
            'og_image'        => $item['image'] ?? '',
        ];
        if (!$model || !class_exists(ProductSeo::class)) {
            return $seo;
        }

        $og_image = static::image((int) $model->og_image);
        $resolved = ProductSeo::resolve(
            [
                'title'             => $item['title'] ?? '',
                'short_description' => (string) $model->short_description,
                'seo_description'   => (string) $model->seo_description,
                'seo_keywords'      => (array) $model->seo_keywords,
                'og_title'          => (string) $model->og_title,
                'og_description'    => (string) $model->og_description,
                'og_image'          => $og_image,
                'media'             => $og_image ? [] : [['url' => $item['image'] ?? '']],
            ],
            ['fallback_image' => '']
        );

        $seo_title = ProductSeo::plain_text($model->seo_title);

        return [
            'seo_title'       => '' !== $seo_title ? $seo_title : $seo['seo_title'],
            'seo_description' => $resolved['description'],
            'seo_keywords'    => implode(', ', $resolved['keywords']),
            'og_title'        => $resolved['og_title'],
            'og_description'  => $resolved['og_description'],
            'og_image'        => $resolved['image']['url'],
        ];
    }

    /**
     * A formatted price without its currency symbol, keeping the store's separators and precision.
     *
     * @param string $formatted e.g. '৳1,024.00' or '1.024,00 €'.
     * @param string $symbol    e.g. '৳'.
     * @return string e.g. '1,024.00'; $formatted when the symbol is not at either end.
     */
    public static function price_amount(string $formatted, string $symbol): string
    {
        if ('' === $symbol) {
            return $formatted;
        }
        $length = strlen($symbol);
        if (substr($formatted, 0, $length) === $symbol) {
            return trim(substr($formatted, $length));
        }
        if (substr($formatted, -$length) === $symbol) {
            return trim(substr($formatted, 0, -$length));
        }

        return $formatted;
    }

    /**
     * One product or variant attachment for the gallery.
     *
     * @param int $id Attachment id.
     * @return Image|null null when it has no image.
     */
    protected static function image(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $url = wp_get_attachment_image_url($id, 'large');
        if (!$url) {
            return null;
        }

        return [
            'id'    => $id,
            'url'   => $url,
            'thumb' => wp_get_attachment_image_url($id, 'medium') ?: $url,
            'alt'   => (string) get_post_meta($id, '_wp_attachment_image_alt', true),
        ];
    }

    /**
     * The product's attributes with their values (the plugin groups them), plus each attribute's
     * type and the value the default variant has (selected_value_id).
     *
     * @param array   $attributes The row's attributes, each with its values.
     * @param array   $variants   The row's variants.
     * @param ProductModel $product The product model with its attributes loaded.
     * @return list<ProductAttribute>
     */
    protected static function selector_attributes($attributes, $variants, $product): array
    {
        $default_variant = null;
        foreach ($variants as $variant) {
            if (!empty($variant['is_default'])) {
                $default_variant = $variant;
                break;
            }
        }
        $default_variant = $default_variant ?? ($variants[0] ?? null);
        $selected_ids    = array_fill_keys($default_variant['attribute_values'] ?? [], true);

        $types = [];
        foreach ($product->attributes->all() as $attribute) {
            $types[(int) $attribute->id] = (string) $attribute->type;
        }

        foreach ($attributes as &$attribute) {
            $attribute_id                   = (int) $attribute['id'];
            $attribute['name']              = wp_strip_all_tags((string) $attribute['name']);
            $attribute['type']              = $types[$attribute_id] ?? '';
            $attribute['selected_value_id'] = null;
            foreach ($attribute['values'] as &$value) {
                $value['value'] = wp_strip_all_tags((string) $value['value']);
                if (isset($selected_ids[$value['id']])) {
                    $attribute['selected_value_id'] = (int) $value['id'];
                }
            }
            unset($value);
        }
        unset($attribute);

        return $attributes;
    }

    /**
     * A field as plain text: dates as DATE_ATOM, tags stripped, '' for anything else.
     *
     * @param mixed $value
     * @return string
     */
    protected static function plain_value($value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        return is_scalar($value) ? wp_strip_all_tags((string) $value) : '';
    }
}

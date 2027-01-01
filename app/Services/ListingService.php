<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Models\Brand;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Collection;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\App\Supports\Utils;
use Kirki\Ecommerce\Framework\Database\Query\Model;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;
use WP;
use WP_Post_Type;
use WP_Query;
use WP_Term;

/**
 * Resolves the category, brand and collection behind a storefront listing page, and its products.
 *
 * @since 1.2.0
 */
class ListingService
{
    /**
     * Post meta of a menu item that points to a listing, with a value such as `brands:12`.
     */
    public const MENU_ITEM_META = '_kirki_ecommerce_listing';

    /**
     * Model and field names of each listing type.
     */
    protected const SOURCES = [
        ListingTypes::CATEGORIES => ['model' => Category::class, 'name' => 'name', 'image' => 'image'],
        ListingTypes::BRANDS => ['model' => Brand::class, 'name' => 'name', 'image' => 'logo'],
        ListingTypes::COLLECTIONS => ['model' => Collection::class, 'name' => 'title', 'image' => 'banner'],
    ];

    /**
     * Whether a listing page can answer the request at its address.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param string $slug Slug of the category, brand or collection.
     * @param WP     $wp   The request as WordPress parsed it.
     * @return bool
     */
    public function accepts_listing(string $type, string $slug, WP $wp)
    {
        return $this->find_active($type, $slug) !== null && !$this->has_existing_content($wp);
    }

    /**
     * Whether a product page can answer the request at an address inside a listing.
     *
     * The listing itself is not checked, because the page redirects when the product is not in it.
     *
     * @since 1.2.0
     *
     * @param string $slug Product slug.
     * @param WP     $wp   The request as WordPress parsed it.
     * @return bool
     */
    public function accepts_product(string $slug, WP $wp)
    {
        $product = Product::query()->where('slug', $slug)->where('status', ProductStatus::PUBLISHED)->first();

        return !empty($product) && !$this->has_existing_content($wp);
    }

    /**
     * Find an active category, brand or collection by slug.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param string $slug Slug of the item.
     * @return Model|null
     */
    public function find_active(string $type, string $slug)
    {
        return $this->active_query($type)->where('slug', $slug)->first() ?: null;
    }

    /**
     * Find an active category, brand or collection by ID.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param int    $id   ID of the item.
     * @return Model|null
     */
    public function find_active_by_id(string $type, int $id)
    {
        return $this->active_query($type)->where('id', $id)->first() ?: null;
    }

    /**
     * Get the name and the page address of every active item of a listing type, by name.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @return array<int, array{label: string, url: string}>
     */
    public function get_links(string $type)
    {
        $name = static::SOURCES[$type]['name'];
        $items = $this->active_query($type)->order_by($name)->get()->all();

        return array_map(function ($item) use ($type, $name) {
            return ['label' => (string) $item->{$name}, 'url' => Url::get_listing_url($type, $item->slug)];
        }, array_values($items));
    }

    /**
     * Get the page addresses of the active items among the given IDs.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param int[]  $ids  IDs of the categories, brands or collections.
     * @return array<int, string> Addresses keyed by ID.
     */
    public function get_urls(string $type, array $ids)
    {
        $urls = [];

        foreach ($this->active_query($type)->where_in('id', $ids)->get()->all() as $item) {
            $urls[$item->id] = Url::get_listing_url($type, $item->slug);
        }

        return $urls;
    }

    /**
     * Find the category, brand or collection behind a listing address. It can be inactive.
     *
     * @since 1.2.0
     *
     * @param string $url An absolute address of this site, or a path that starts with a slash.
     * @return array{type: string, id: int|null}|null The ID is null when no item has the slug; null for any other address.
     */
    public function find_by_url(string $url)
    {
        $home = untrailingslashit(home_url());
        $path = strpos($url, $home . '/') === 0 ? substr($url, strlen($home)) : $url;

        if (!preg_match('#^/([a-z]+)/([^/?\#]+)/?$#', $path, $matches) || !isset(static::SOURCES[$matches[1]])) {
            return null;
        }

        $item = static::SOURCES[$matches[1]]['model']::query()->where('slug', $matches[2])->first();

        return ['type' => $matches[1], 'id' => $item ? $item->id : null];
    }

    /**
     * Get the product list filter that selects the products of a listing.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param Model  $item The category, brand or collection.
     * @return array<string, int|int[]> Values for ProductListFilterDTO.
     */
    public function get_product_filter(string $type, Model $item)
    {
        if ($type === ListingTypes::BRANDS) {
            return ['brand_id' => $item->id];
        }

        if ($type === ListingTypes::COLLECTIONS) {
            return ['collection_id' => $item->id];
        }

        return ['category_ids' => $this->get_category_tree_ids($item->id)];
    }

    /**
     * Whether a product is in a listing.
     *
     * @since 1.2.0
     *
     * @param string  $type    One of the ListingTypes constants.
     * @param Model   $item    The category, brand or collection.
     * @param Product $product The product.
     * @return bool
     */
    public function has_product(string $type, Model $item, Product $product)
    {
        if ($type === ListingTypes::BRANDS) {
            return (int) $product->brand_id === $item->id;
        }

        if ($type === ListingTypes::COLLECTIONS) {
            return in_array($item->id, array_map('intval', $product->collections->pluck('id')->all()), true);
        }

        $category_ids = array_map('intval', $product->categories->pluck('id')->all());

        return array_intersect($this->get_category_tree_ids($item->id), $category_ids) !== [];
    }

    /**
     * Turn a category, brand or collection into the data of its listing page.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @param Model  $item The category, brand or collection.
     * @return array<string, mixed>
     */
    public function to_array(string $type, Model $item)
    {
        $source = static::SOURCES[$type];

        return [
            'type' => $type,
            'id' => $item->id,
            'slug' => $item->slug,
            'name' => (string) $item->{$source['name']},
            'description' => (string) $item->description,
            'image' => MediaAttachment::make($item->{$source['image']}),
            'url' => Url::get_listing_url($type, $item->slug),
            'seo_title' => $type === ListingTypes::COLLECTIONS ? (string) $item->seo_title : '',
            'seo_description' => $type === ListingTypes::COLLECTIONS ? (string) $item->seo_description : '',
        ];
    }

    /**
     * Get the links to the direct, active child categories of a category.
     *
     * @since 1.2.0
     *
     * @param Model $category The category.
     * @return array<int, array{label: string, url: string}>
     */
    public function get_child_links(Model $category)
    {
        $children = $this->active_query(ListingTypes::CATEGORIES)
            ->where('parent_id', $category->id)
            ->order_by('ordering')
            ->get()
            ->all();

        return array_map([$this, 'make_category_link'], array_values($children));
    }

    /**
     * Get the links to the active parent categories of a category, from the top level down.
     *
     * @since 1.2.0
     *
     * @param Model $category The category.
     * @return array<int, array{label: string, url: string}>
     */
    public function get_parent_links(Model $category)
    {
        $links = [];
        $visited = [$category->id => true];
        $parent_id = $category->parent_id;

        while ($parent_id && !isset($visited[$parent_id])) {
            $visited[$parent_id] = true;
            $parent = Category::find($parent_id);

            if (empty($parent)) {
                break;
            }

            if ($parent->is_active) {
                array_unshift($links, $this->make_category_link($parent));
            }

            $parent_id = $parent->parent_id;
        }

        return $links;
    }

    /**
     * Get the breadcrumb link above a product: the listing in the address, else the deepest active category, else the Shop page.
     *
     * @since 1.2.0
     *
     * @param array<string, mixed> $product The product resource array, with `listing` on an address inside a listing.
     * @return array{label: string, url: string}
     */
    public function get_product_parent_link(array $product)
    {
        if (!empty($product['listing'])) {
            return ['label' => $product['listing']['name'], 'url' => $product['listing']['url']];
        }

        $active_categories = [];

        foreach ($product['categories'] ?? [] as $category) {
            if (!empty($category['is_active'])) {
                $active_categories[] = $category;
            }
        }

        $category = Utils::get_deepest_category($active_categories);

        if ($category !== null) {
            return [
                'label' => (string) $category['name'],
                'url' => Url::get_listing_url(ListingTypes::CATEGORIES, $category['slug']),
            ];
        }

        return ['label' => __('Shop', 'kirki-ecommerce'), 'url' => Url::get_shop_url()];
    }

    /**
     * Replace the product addresses of a product card list with addresses inside a listing.
     *
     * @since 1.2.0
     *
     * @param array<int, array<string, mixed>> $cards ShopProductResource arrays.
     * @param string                           $type  One of the ListingTypes constants.
     * @param string                           $slug  Slug of the category, brand or collection.
     * @return array<int, array<string, mixed>>
     */
    public function add_listing_to_cards(array $cards, string $type, string $slug)
    {
        return array_map(function ($card) use ($type, $slug) {
            if (!empty($card)) {
                $card['product_url'] = Url::get_listing_product_url($type, $slug, $card['slug']);
            }

            return $card;
        }, $cards);
    }

    /**
     * Whether WordPress itself shows published content at the requested address.
     *
     * Runs the query that WordPress would run, so permalink structures, category
     * bases and the post types and taxonomies of other plugins need no own rules.
     *
     * @since 1.2.0
     *
     * @param WP $wp The request as WordPress parsed it.
     * @return bool
     */
    protected function has_existing_content(WP $wp)
    {
        // An empty query is the home page: no pretty permalinks, or an old rewrite rule of a removed plugin.
        if (empty(array_filter($wp->query_vars)) || isset($wp->query_vars['error'])) {
            return false;
        }

        $query = new WP_Query(array_merge($wp->query_vars, [
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ]));

        if ($query->have_posts()) {
            return true;
        }

        $queried_object = $query->get_queried_object();

        // WordPress shows the archive of a term or a post type also when it has no posts.
        return $queried_object instanceof WP_Term || $queried_object instanceof WP_Post_Type;
    }

    /**
     * Get the ID of a category and of all active categories below it.
     *
     * An inactive category cuts off everything below it.
     *
     * @since 1.2.0
     *
     * @param int $category_id The category.
     * @return int[]
     */
    protected function get_category_tree_ids(int $category_id)
    {
        $children = [];

        foreach ($this->active_query(ListingTypes::CATEGORIES)->select(['id', 'parent_id'])->get()->all() as $category) {
            $children[(int) $category->parent_id][] = (int) $category->id;
        }

        $found = [$category_id => true];
        $queue = [$category_id];

        while ($queue !== []) {
            foreach ($children[array_shift($queue)] ?? [] as $child_id) {
                // A wrong parent loop in the data must not hang the page.
                if (!isset($found[$child_id])) {
                    $found[$child_id] = true;
                    $queue[] = $child_id;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * Start a query for the active items of a listing type.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @return \Kirki\Ecommerce\Framework\Database\Query\QueryBuilder
     */
    protected function active_query(string $type)
    {
        return static::SOURCES[$type]['model']::query()->where('is_active', 1);
    }

    /**
     * Build the link to a category page.
     *
     * @since 1.2.0
     *
     * @param Model $category The category.
     * @return array{label: string, url: string}
     */
    protected function make_category_link(Model $category)
    {
        return [
            'label' => (string) $category->name,
            'url' => Url::get_listing_url(ListingTypes::CATEGORIES, $category->slug),
        ];
    }
}

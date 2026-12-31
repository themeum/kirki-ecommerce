<?php

/** Store pages (product index, product details, cart): render their Kirki page. */

namespace Kirki\EcommerceElements;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Collections\BrandCollection;
use Kirki\EcommerceElements\Collections\CategoryCollection;
use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Collections\ReviewCollection;
use Kirki\EcommerceElements\Collections\StoreCollectionCollection;
use Kirki\EcommerceElements\Resource\CategoryResource;
use Kirki\EcommerceElements\Resource\ReviewResource;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\HelperFunctions;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The store pages are made from Pages > Ecommerce (Ecommerce/src/main.js):
 *
 *   Storefront       utility page, type kirki_ecommerce_product_index
 *   Cart             utility page, type kirki_ecommerce_cart
 *   Product details  template (kirki_template), condition { type: 'kirki_ecommerce_products', where: 'single' }
 *   Category, Brand, Collection  templates, condition { type: 'kirki_ecommerce_categories' | 'kirki_ecommerce_brands' |
 *                    'kirki_ecommerce_store_collections', where: 'single' } (ITEM_PAGES)
 *
 * The item pages are templates so they get Kirki's template features: the editor's item
 * selector (the item to preview, condition_items()), and SEO from the item's fields. The others show no item, so they stay utility pages.
 *
 * kirki-ecommerce routes these URLs to its own views; on template_include they are swapped for
 * the Kirki page, before Kirki picks the page's header and footer (TemplateRedirection, 9999).
 */
class TemplateInclude
{
    /** Item types that can have their own page, see page_context(). */
    protected const PAGE_ITEM_TYPES = [
        'kirki_ecommerce_product',
        'kirki_ecommerce_category',
        'kirki_ecommerce_brand',
        'kirki_ecommerce_store_collection',
    ];

    public const PRODUCTS = 'kirki_ecommerce_products';

    /** kirki-ecommerce view => utility page type. */
    protected const VIEWS = [
        'kirki-ecommerce/resources/views/site/shop.php' => 'kirki_ecommerce_product_index',
        'kirki-ecommerce/resources/views/site/cart.php' => 'kirki_ecommerce_cart',
    ];

    /**
     * Item pages: template condition type => collection source, and the plugin's view and Url method of the page.
     * The item's type (the collection's item_type()) is the render option and the SEO query var that hold the item.
     *
     * A product page is a view of the plugin. The category, brand and collection pages have no plugin view yet: this
     * module serves their URLs (ItemPageUrls). When kirki-ecommerce ships them, uncomment the "PLUGIN URLS" lines and
     * follow the steps in ItemPageUrls.
     */
    public const ITEM_PAGES = [
        'kirki_ecommerce_products'          => [
            'view'       => 'kirki-ecommerce/resources/views/site/shop/single.php',
            'url'        => 'get_product_url',
            'collection' => ProductCollection::class,
        ],
        'kirki_ecommerce_categories'        => [
            // PLUGIN URLS (off until kirki-ecommerce ships /categories/{slug}):
            // 'view' => 'kirki-ecommerce/resources/views/site/category.php',
            // 'url'  => 'get_category_url',
            'collection' => CategoryCollection::class,
        ],
        'kirki_ecommerce_brands'            => [
            // PLUGIN URLS (off until kirki-ecommerce ships /brands/{slug}):
            // 'view' => 'kirki-ecommerce/resources/views/site/brand.php',
            // 'url'  => 'get_brand_url',
            'collection' => BrandCollection::class,
        ],
        'kirki_ecommerce_store_collections' => [
            // PLUGIN URLS (off until kirki-ecommerce ships /collections/{slug}):
            // 'view' => 'kirki-ecommerce/resources/views/site/collection.php',
            // 'url'  => 'get_collection_url',
            'collection' => StoreCollectionCollection::class,
        ],
    ];

    /** Utility page types of the store pages (kirki_utility_page_type_constant). */
    public function add_utility_page_type_constant($constants)
    {
        $constants['KIRKI_ECOM_PRODUCT_INDEX'] = 'kirki_ecommerce_product_index';
        $constants['KIRKI_ECOM_CART']          = 'kirki_ecommerce_cart';
        return $constants;
    }

    /**
     * The items the editor's item selector lists for an item page template (product, category, brand or
     * collection; kirki_template_condition_items, CollectionItem::get_items_from_condition()).
     *
     * @param array  $data       [['ID' => id, 'title' => title], ...]
     * @param array  $conditions The template's conditions.
     * @param string $search
     * @param int    $limit
     * @return array
     */
    public function condition_items($data, $conditions, $search, $limit)
    {
        $collection = static::item_collection((array) ($conditions[0] ?? []));
        if (!$collection) {
            return $data;
        }

        // The category collection lists the top-level categories only; the selector lists any category that has products.
        if ($collection instanceof CategoryCollection) {
            foreach (CategoryResource::with_products((string) $search, (int) $limit) as $category) {
                $data[] = [
                    'ID'    => $category['id'],
                    'title' => $category['path'],
                ];
            }

            return $data;
        }

        $query = CollectionQuery::from_args(
            [
                'item_per_page' => $limit,
                'q'             => $search,
            ]
        );
        foreach ($collection->items($query)->items as $item) {
            $data[] = [
                'ID'    => $item['id'] ?? '',
                'title' => $item['title'] ?? '',
            ];
        }

        return $data;
    }

    /**
     * Values of the item picked in the editor (or the first item) for an item page template's
     * SEO preview (kirki_template_seo_post_data, PageSettings::get_seo_post_data()): field id => value.
     *
     * @param array      $data      Field id => value.
     * @param array|null $condition The template's first condition.
     * @param string     $item_id   The item picked in the editor, '' for none.
     * @return array
     */
    public function seo_post_data($data, $condition, $item_id)
    {
        $collection = static::item_collection((array) $condition);
        if (!$collection) {
            return $data;
        }

        $item = $item_id ? $collection->find_item($item_id) : null;
        if (empty($item)) {
            $item = static::first_item($collection);
        }
        if (empty($item)) {
            return $data;
        }

        foreach ($collection->fields() as $field) {
            $value                = (string) $collection->field_value($item, $field['id']);
            $data[$field['id']] = 'image' === $field['type'] ? ['url' => $value] : $value;
        }

        return $data;
    }

    /**
     * An item page whose template has no SEO title (a cleared title; new templates get the item's SEO from
     * seoSettings in Ecommerce/src/main.js) is titled with the item's SEO title, else the title of a category,
     * brand or collection. Runs after Kirki's SEO title (PluginInitEvents, 10).
     *
     * @param array $parts document_title_parts.
     * @return array
     */
    public function default_document_title($parts)
    {
        if (!empty($parts['title'])) {
            return $parts;
        }

        foreach (static::ITEM_PAGES as $type => $page) {
            $item = get_query_var((new $page['collection']())->item_type());
            if (!is_array($item)) {
                continue;
            }

            $title = !empty($item['seo_title']) ? $item['seo_title'] : (static::PRODUCTS === $type ? '' : ($item['title'] ?? ''));
            if ($title) {
                $parts['title'] = $title;
            }
        }

        return $parts;
    }

    /**
     * The page context of a page that shows one item (kirki_current_page_context, wp_kirki.context). Kirki's collection
     * endpoint loads the item from it, so a collection with relation "Inherit" keeps its parent after the first page.
     * The item is in the query var named after its item type, see product_details_options().
     *
     * @param array $context Empty when Kirki does not know the page.
     * @return array
     */
    public function page_context($context)
    {
        if (!empty($context)) {
            return $context;
        }

        foreach (static::PAGE_ITEM_TYPES as $item_type) {
            $item = get_query_var($item_type);
            if (is_array($item) && !empty($item['id'])) {
                return [
                    'type'      => 'external_item',
                    'item_type' => $item_type,
                    'id'        => $item['id'],
                ];
            }
        }

        return $context;
    }

    /**
     * The store URL of a store page for the editor (kirki_page_preview_url, PageUrl::get_preview_url()):
     * the shop, the cart, or the first item for an item page template.
     *
     * @param string $url     '' to keep Kirki's URL.
     * @param int    $page_id
     * @return string
     */
    public function preview_url($url, $page_id)
    {
        if (!class_exists(Url::class)) {
            return $url;
        }

        $utility_type = get_post_meta($page_id, 'kirki_utility_page_type', true);
        if ('kirki_ecommerce_product_index' === $utility_type) {
            return Url::get_shop_url();
        }
        if ('kirki_ecommerce_cart' === $utility_type) {
            return Url::get_cart_url();
        }

        $conditions = get_post_meta($page_id, 'kirki_template_conditions', true);
        $condition  = (array) ($conditions[0] ?? []);
        $collection = static::item_collection($condition);
        if (!$collection) {
            return $url;
        }

        $item = static::first_item($collection);
        if (empty($item['slug'])) {
            return $url;
        }

        return static::item_url($condition['type'], $item['slug']);
    }

    /** The item an item page previews when none is picked: the first category that has products, else the first item. */
    protected static function first_item(CollectionSource $collection): ?array
    {
        $item = $collection instanceof CategoryCollection ? (CategoryResource::with_products('', 1)[0] ?? null) : null;

        return $item ?? $collection->items(CollectionQuery::from_args(['item_per_page' => 1]))->items[0] ?? null;
    }

    /** The storefront URL of an item's page: the plugin's (Url method of ITEM_PAGES) or, for now, this module's. */
    protected static function item_url(string $type, string $slug): string
    {
        $method = static::ITEM_PAGES[$type]['url'] ?? '';
        if ($method) {
            return Url::{$method}($slug);
        }

        // MODULE URLS begin (remove when kirki-ecommerce ships its own URLs, see ItemPageUrls)
        return ItemPageUrls::url($type, $slug);
        // MODULE URLS end
    }

    /** The collection of an item page template's condition, null for any other condition. */
    protected static function item_collection(array $condition): ?CollectionSource
    {
        $page = static::ITEM_PAGES[$condition['type'] ?? ''] ?? null;

        return $page && 'single' === ($condition['where'] ?? '') ? new $page['collection']() : null;
    }

    public function may_be_change_template($template)
    {
        $options = null;
        // MODULE URLS begin (remove when kirki-ecommerce ships its own URLs, see ItemPageUrls)
        $type = ItemPageUrls::current_type();
        if (isset(static::ITEM_PAGES[$type])) {
            $options = $this->item_options($type);
        }
        // MODULE URLS end
        foreach (static::VIEWS as $view => $utility_type) {
            if (false !== strpos((string) $template, $view)) {
                $options = $this->utility_options($utility_type);
                break;
            }
        }
        if (!$options) {
            foreach (static::ITEM_PAGES as $type => $page) {
                if (isset($page['view']) && false !== strpos((string) $template, $page['view'])) {
                    $options = $this->item_options($type);
                    break;
                }
            }
        }
        if (!$options) {
            return $template;
        }

        $page_id = $options['kirki_template_id'];
        set_query_var(
            'kirki_custom_data',
            [
                'kirki_template_content' => $this->render_template($page_id, $options),
                'kirki_template_id'      => $page_id,
            ]
        );

        return KIRKI_FULL_CANVAS_TEMPLATE_PATH;
    }

    /**
     * Older templates lack the Reviews enabled condition. Only hide the dedicated review
     * section, since a product page can also contain standalone review controls.
     */
    protected function render_template(int $page_id, array $options)
    {
        $html = apply_filters('kirki_html_generator', '', $page_id, $options);
        if (!isset($options['kirki_ecommerce_product']) || !$html || ReviewResource::is_available()) {
            return $html;
        }

        $data = HelperFunctions::is_kirki_type_data($page_id);
        $blocks = $data['blocks'] ?? [];
        $review_type = (new ReviewCollection())->collection_type();
        $sections = [];
        foreach ($blocks as $block) {
            $filter = $block['properties']['collectionFilter'] ?? [];
            if (!in_array($filter['key'] ?? '', ['review_sort', 'review_rating', 'review_filter'], true)) {
                continue;
            }

            $collection = $blocks[$filter['collectionId'] ?? ''] ?? [];
            if ($review_type !== ($collection['properties']['dynamicContent']['collectionType'] ?? '')) {
                continue;
            }

            // The bundled templates put the toolbar and the collection under the same wrapper.
            $section = $collection['parentId'] ?? '';
            $toolbar = $blocks[$block['parentId'] ?? ''] ?? [];
            if ('div' === ($blocks[$section]['name'] ?? '') && $section === ($toolbar['parentId'] ?? '')) {
                $sections[$section] = true;
            }
        }

        if (!$sections) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            if (
                isset($sections[$tags->get_attribute('data-kirki')])
                && null === $tags->get_attribute('kirki-ecom-item')
            ) {
                $tags->set_attribute('hidden', true);
                $tags->set_attribute('data-element_hide', 'true');
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * Render options of an item page template with the URL's item, null without a template or an item.
     *
     * @param string $type The template's condition type (a key of ITEM_PAGES).
     */
    protected function item_options(string $type): ?array
    {
        $template_id = static::find_template($type);
        if (!$template_id) {
            return null;
        }

        global $wp_query;
        $class      = static::ITEM_PAGES[$type]['collection'];
        $collection = new $class();
        $slug       = sanitize_title((string) ($wp_query->query_vars['kirki_ecommerce_p_slug'] ?? ''));
        $item       = $collection->find_item($slug, 'slug');
        if (empty($item)) {
            return null;
        }

        // For the template's SEO fields (Preview::getSeoValue()).
        $item_type = $collection->item_type();
        set_query_var($item_type, $item);

        return [
            'kirki_template_id' => $template_id,
            // itemType makes the page act like a collection item, so a collection with relation "Inherit"
            // gets this item as its parent (related products, the products of a category).
            'itemType'          => $item_type,
            $item_type          => $item,
        ];
    }

    /**
     * Render options of a utility store page, null without one. The page context (wp_kirki.context)
     * points to the utility page, like Kirki's own utility pages, so collections send it to the
     * collection API and pagination and filters read their blocks from it.
     */
    protected function utility_options(string $type): ?array
    {
        $page = HelperFunctions::find_utility_page_for_this_context($type);
        if (!$page) {
            return null;
        }

        set_query_var('kirki_utility_page_type', $type);
        set_query_var('kirki_utility_page_id', $page['id']);

        return [
            'kirki_template_id'     => $page['id'],
            'kirki_utility_page_id' => $page['id'],
        ];
    }

    /**
     * The published template of an item page.
     *
     * @param string $type The template's condition type; product details when not given.
     * @return int Template post id, 0 when there is none.
     */
    public static function find_template(string $type = self::PRODUCTS): int
    {
        $ids = get_posts(
            [
                'post_type'   => 'kirki_template',
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields'      => 'ids',
            ]
        );

        foreach ($ids as $id) {
            $condition = (array) (get_post_meta($id, 'kirki_template_conditions', true)[0] ?? []);
            if ($type === ($condition['type'] ?? '') && 'single' === ($condition['where'] ?? '')) {
                return (int) $id;
            }
        }

        return 0;
    }
}

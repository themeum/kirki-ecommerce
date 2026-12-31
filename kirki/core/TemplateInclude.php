<?php

/** Store pages (product index, product details, cart): render their Kirki page. */

namespace Kirki\EcommerceElements;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Collections\ReviewCollection;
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
 *
 * The product details page is a template so it gets Kirki's template features: the editor's item
 * selector (the product to preview, condition_items()), and SEO from the product's fields. The others show no item, so they stay utility pages.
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

    /** kirki-ecommerce view => utility page type ('' for the product details template). */
    protected const VIEWS = [
        'kirki-ecommerce/resources/views/site/shop/single.php' => '',
        'kirki-ecommerce/resources/views/site/shop.php'        => 'kirki_ecommerce_product_index',
        'kirki-ecommerce/resources/views/site/cart.php'        => 'kirki_ecommerce_cart',
    ];

    /** Utility page types of the store pages (kirki_utility_page_type_constant). */
    public function add_utility_page_type_constant($constants)
    {
        $constants['KIRKI_ECOM_PRODUCT_INDEX'] = 'kirki_ecommerce_product_index';
        $constants['KIRKI_ECOM_CART']          = 'kirki_ecommerce_cart';
        return $constants;
    }

    /**
     * The products the editor's item selector lists for the product details template
     * (kirki_template_condition_items, CollectionItem::get_items_from_condition()).
     *
     * @param array  $data       [['ID' => id, 'title' => title], ...]
     * @param array  $conditions The template's conditions.
     * @param string $search
     * @param int    $limit
     * @return array
     */
    public function condition_items($data, $conditions, $search, $limit)
    {
        if (!static::is_product_details((array) ($conditions[0] ?? []))) {
            return $data;
        }

        $query = CollectionQuery::from_args(
            [
                'item_per_page' => $limit,
                'q'             => $search,
            ]
        );
        foreach ((new ProductCollection())->items($query)->items as $product) {
            $data[] = [
                'ID'    => $product['id'] ?? '',
                'title' => $product['title'] ?? '',
            ];
        }

        return $data;
    }

    /**
     * Values of the product picked in the editor (or the first product) for the product details template's
     * SEO preview (kirki_template_seo_post_data, PageSettings::get_seo_post_data()): field id => value.
     *
     * @param array      $data      Field id => value.
     * @param array|null $condition The template's first condition.
     * @param string     $item_id   The product picked in the editor, '' for none.
     * @return array
     */
    public function seo_post_data($data, $condition, $item_id)
    {
        if (!static::is_product_details((array) $condition)) {
            return $data;
        }

        $collection = new ProductCollection();
        $product    = $item_id ? $collection->find_item($item_id) : null;
        if (empty($product)) {
            $query   = CollectionQuery::from_args(['item_per_page' => 1]);
            $product = $collection->items($query)->items[0] ?? null;
        }
        if (empty($product)) {
            return $data;
        }

        foreach ($collection->fields() as $field) {
            $value                = (string) $collection->field_value($product, $field['id']);
            $data[$field['id']] = 'image' === $field['type'] ? ['url' => $value] : $value;
        }

        return $data;
    }

    /**
     * A product details page whose template has no SEO title (a cleared title; new templates get the
     * product's SEO from seoSettings in Ecommerce/src/main.js) is titled with the product's SEO title. Runs after Kirki's SEO title (PluginInitEvents, 10).
     *
     * @param array $parts document_title_parts.
     * @return array
     */
    public function default_document_title($parts)
    {
        $product = get_query_var('kirki_ecommerce_product');
        if (empty($parts['title']) && is_array($product) && !empty($product['seo_title'])) {
            $parts['title'] = $product['seo_title'];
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
     * the shop, the cart, or the first product for the product details template.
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
        if (!static::is_product_details((array) ($conditions[0] ?? []))) {
            return $url;
        }

        $query   = CollectionQuery::from_args(['item_per_page' => 1]);
        $product = (new ProductCollection())->items($query)->items[0] ?? null;

        return empty($product['slug']) ? $url : Url::get_product_url($product['slug']);
    }

    protected static function is_product_details(array $condition): bool
    {
        return static::PRODUCTS === ($condition['type'] ?? '') && 'single' === ($condition['where'] ?? '');
    }

    public function may_be_change_template($template)
    {
        foreach (static::VIEWS as $view => $utility_type) {
            if (false === strpos((string) $template, $view)) {
                continue;
            }

            $options = '' === $utility_type ? $this->product_details_options() : $this->utility_options($utility_type);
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

        return $template;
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
            if (isset($sections[$tags->get_attribute('data-kirki')])
                && null === $tags->get_attribute('kirki-ecom-item')) {
                $tags->set_attribute('hidden', true);
                $tags->set_attribute('data-element_hide', 'true');
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * Render options of the product details template with the URL's product, null without one.
     */
    protected function product_details_options(): ?array
    {
        $template_id = static::find_template();
        if (!$template_id) {
            return null;
        }

        global $wp_query;
        $slug    = sanitize_title((string) ($wp_query->query_vars['kirki_ecommerce_p_slug'] ?? ''));
        $product = (new ProductCollection())->find_item($slug, 'slug');
        if (empty($product)) {
            return null;
        }

        // For the template's SEO fields (Preview::getSeoValue()).
        set_query_var('kirki_ecommerce_product', $product);

        return [
            'kirki_template_id'       => $template_id,
            // itemType makes the page act like a product collection item, so a collection
            // with relation "Inherit" gets this product as its parent (related products).
            'itemType'                => 'kirki_ecommerce_product',
            'kirki_ecommerce_product' => $product,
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
     * The published product details template.
     *
     * @return int Template post id, 0 when there is none.
     */
    public static function find_template(): int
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
            $condition = get_post_meta($id, 'kirki_template_conditions', true)[0] ?? [];
            if (static::is_product_details((array) $condition)) {
                return (int) $id;
            }
        }

        return 0;
    }
}

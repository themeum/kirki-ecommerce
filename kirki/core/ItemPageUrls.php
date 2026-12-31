<?php

/** MODULE URLS: /categories/{slug}, /brands/{slug} and /collections/{slug}, served by this module. */

namespace Kirki\EcommerceElements;

defined('ABSPATH') || exit;

/**
 * Stand-in for the plugin's own category, brand and collection pages, which kirki-ecommerce has not shipped yet.
 * This whole file is a temporary part: it exists so the module can serve these URLs on its own.
 *
 * Switch off when kirki-ecommerce ships its own URLs (4 steps, search for "MODULE URLS" and "PLUGIN URLS"):
 *   1. KirkiCore::bootstrap(): comment the "MODULE URLS" block (the `parse_request` hook).
 *   2. TemplateInclude::ITEM_PAGES: uncomment the "PLUGIN URLS" lines (`view` and `url`) of the three pages.
 *   3. TemplateInclude::may_be_change_template() and ::item_url(): comment the "MODULE URLS" blocks.
 *   4. Delete this file. Nothing else uses it.
 */
class ItemPageUrls
{
    /** Query var that holds the template condition type of the page being served. */
    public const PAGE_VAR = 'kirki_ecommerce_item_page';

    /** Template condition type => URL prefix. */
    public const PREFIXES = [
        'kirki_ecommerce_categories'        => 'categories',
        'kirki_ecommerce_brands'            => 'brands',
        'kirki_ecommerce_store_collections' => 'collections',
    ];

    /**
     * Serves the three URLs (parse_request, priority 5), like the plugin's router does for its own routes: the
     * request gets this module's query vars, and TemplateInclude::may_be_change_template() renders the template.
     * Any other case is left alone, so WordPress answers as before (a 404 for an unknown or inactive slug, a missing
     * template, or a published page with the slug of the prefix).
     *
     * @param \WP $wp
     */
    public function intercept_request($wp)
    {
        if (!preg_match('#^(categories|brands|collections)/([^/]+)$#', trim((string) $wp->request, '/'), $match)) {
            return;
        }

        $page = get_page_by_path($match[1]);
        if ($page && 'publish' === $page->post_status) {
            return;
        }

        $type = array_search($match[1], static::PREFIXES, true);
        $slug = sanitize_title($match[2]);
        $class = TemplateInclude::ITEM_PAGES[$type]['collection'];
        if (!TemplateInclude::find_template($type) || !(new $class())->find_item($slug, 'slug')) {
            return;
        }

        $wp->query_vars = [
            static::PAGE_VAR         => $type,
            'kirki_ecommerce_p_slug' => $slug,
        ];
        add_filter('redirect_canonical', '__return_false');
    }

    /** The template condition type of the page being served, '' for any other request. */
    public static function current_type(): string
    {
        return (string) get_query_var(static::PAGE_VAR);
    }

    /** The URL of an item's page, '' for a type this module does not serve. */
    public static function url(string $type, string $slug): string
    {
        $prefix = static::PREFIXES[$type] ?? '';

        return $prefix ? home_url(user_trailingslashit($prefix . '/' . $slug)) : '';
    }
}

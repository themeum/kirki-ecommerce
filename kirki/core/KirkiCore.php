<?php

/** Boots the Kirki builder module: its constants and every WordPress / Kirki hook. */

namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Collections\CollectionRegistry;
use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRenderer;

defined('ABSPATH') || exit;

/**
 * Only connects hooks to the classes that handle them, so this is the one place to see what the
 * module hooks into. REST routes are in kirki/routes/api.php, loaded by the plugin's router
 * (bootstrap/app.php).
 */
class KirkiCore
{
    /**
     * Called by kirki-ecommerce.php on plugins_loaded, only when Kirki is active.
     */
    public static function bootstrap()
    {
        define('KIRKI_ECOM_ELEMENTS_PATH', KIRKI_ECOMMERCE_PLUGIN_PATH . 'kirki/');
        define('KIRKI_ECOM_ELEMENTS_URL', KIRKI_ECOMMERCE_PLUGIN_URL . 'kirki/');

        $asset               = new Asset();
        $template_include    = new TemplateInclude();
        $library_provider    = new LibraryProvider();
        $collection_registry = new CollectionRegistry();
        $visibility          = new VisibilityConditions();

        // Editor and frontend scripts: after Kirki enqueues its 'kirki' frontend script (10).
        add_action('wp_enqueue_scripts', [$asset, 'enqueue'], 20);

        // Store pages (product index, product details, cart) render their Kirki page: after
        // kirki-ecommerce picks its view (10), before Kirki picks the header and footer (9999).
        add_filter('template_include', [$template_include, 'may_be_change_template'], 9990);
        // MODULE URLS begin (remove when kirki-ecommerce ships its own URLs, see ItemPageUrls)
        add_action('parse_request', [new ItemPageUrls(), 'intercept_request'], 5);
        // MODULE URLS end
        add_filter('kirki_utility_page_type_constant', [$template_include, 'add_utility_page_type_constant']);
        // Products for the editor's item selector of the product details template.
        add_filter('kirki_template_condition_items', [$template_include, 'condition_items'], 10, 4);
        // Its SEO: the picked product's values in the editor's preview, the product's SEO title by default.
        add_filter('kirki_template_seo_post_data', [$template_include, 'seo_post_data'], 10, 3);
        add_filter('document_title_parts', [$template_include, 'default_document_title'], 11);
        // The page's item (e.g. the product) as the page context, so collection requests (pagination, filters) keep it as their parent.
        add_filter('kirki_current_page_context', [$template_include, 'page_context']);
        // The editor's URL of the store pages (publish popover).
        add_filter('kirki_page_preview_url', [$template_include, 'preview_url'], 10, 2);

        // kirki-ecommerce assets in Kirki's library.
        add_filter('kirki_library_asset_sources', [$library_provider, 'register_source'], 10, 2);

        // Product, category, brand and wishlist collections.
        add_filter('kirki_collection_sources', [$collection_registry, 'register']);

        // Visibility conditions on review data (verified badge, reply block, "Write a review" for who may).
        add_filter('kirki_visibility_condition_fields', [$visibility, 'fields'], 10, 2);
        add_filter('kirki_visibility_condition_check_' . VisibilityConditions::SOURCE, [$visibility, 'check'], 10, 3);

        // Blocks with source "KirkiEcommerce".
        add_filter(
            'kirki_element_generator_KirkiEcommerce',
            function ($html, $props) {
                return (new ElementGenerator($props))->generate($html);
            },
            10,
            2
        );

        // Not in the editor: the canvas shows global assets where they are designed.
        if (!Asset::is_editor()) {
            GlobalAssetRenderer::hook();
        }
    }
}

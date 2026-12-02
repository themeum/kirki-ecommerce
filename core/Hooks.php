<?php
/** Every WordPress / Kirki hook of the ecommerce module. */
namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Collections\CollectionRegistry;
use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only connects hooks to the classes that handle them, so this is the one place to see what the
 * module hooks into. REST routes are in routes/api.php.
 */
class Hooks {
	public static function register() {
		$asset               = new Asset();
		$template_include    = new TemplateInclude();
		$library_provider    = new LibraryProvider();
		$collection_registry = new CollectionRegistry();

		// Editor and frontend scripts.
		add_action( 'wp_enqueue_scripts', array( $asset, 'enqueue' ), 1 );

		// Store pages (product index, product details, cart) render their Kirki page: after
		// kirki-ecommerce picks its view (10), before Kirki picks the header and footer (9999).
		add_filter( 'template_include', array( $template_include, 'may_be_change_template' ), 9990 );
		add_filter( 'kirki_utility_page_type_constant', array( $template_include, 'add_utility_page_type_constant' ) );
		// Products for the editor's item selector of the product details template.
		add_filter( 'kirki_template_condition_items', array( $template_include, 'condition_items' ), 10, 4 );
		// Its SEO: the picked product's values in the editor's preview, the product's title by default.
		add_filter( 'kirki_template_seo_post_data', array( $template_include, 'seo_post_data' ), 10, 3 );
		add_filter( 'kirki_page_seo_settings', array( $template_include, 'default_seo_settings' ), 10, 2 );
		add_filter( 'document_title_parts', array( $template_include, 'default_document_title' ), 11 );
		// The editor's URL of the store pages (publish popover).
		add_filter( 'kirki_page_preview_url', array( $template_include, 'preview_url' ), 10, 2 );

		// kirki-ecommerce assets in Kirki's library.
		add_filter( 'kirki_library_asset_sources', array( $library_provider, 'register_source' ), 10, 2 );

		// Product, category, brand and wishlist collections.
		add_filter( 'kirki_collection_sources', array( $collection_registry, 'register' ) );

		// Blocks with source "KirkiEcommerce".
		add_filter(
			'kirki_element_generator_KirkiEcommerce',
			function ( $html, $props ) {
				return ( new ElementGenerator( $props ) )->generate( $html );
			},
			10,
			2
		);

		// Not in the editor: the canvas shows global assets where they are designed.
		if ( ! Asset::is_editor() ) {
			GlobalAssetRenderer::hook();
		}
	}
}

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

		// Editor and frontend scripts: after Kirki enqueues its 'kirki' frontend script (10).
		add_action( 'wp_enqueue_scripts', array( $asset, 'enqueue' ), 20 );

		// Store pages (product index, product details, cart) render their utility page.
		add_filter( 'template_include', array( $template_include, 'may_be_change_template' ), 99999 );
		add_filter( 'kirki_utility_page_type_constant', array( $template_include, 'add_utility_page_type_constant' ) );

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

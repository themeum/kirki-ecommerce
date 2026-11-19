<?php
/** Ecommerce base elements. */
namespace Kirki\EcommerceElements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// PSR-4: Kirki\EcommerceElements\Renderers\Actions\EcomAction => controller/Renderers/Actions/EcomAction.php.
// Own loader, not Kirki's composer: this module ships outside the Kirki plugin.
spl_autoload_register(
	function ( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$file = __DIR__ . '/controller/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

class EcommerceElements {
	public function __construct() {
		add_filter( 'kirki_collection_sources', array( $this, 'register_collection_sources' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 1 );
		add_filter( 'kirki_element_generator_KirkiEcommerce', array( $this, 'render_element' ), 10, 2 );

		// Not in the editor: the canvas shows global assets where they are designed.
		if ( ! isset( $_GET['action'] ) || 'kirki' !== $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			GlobalAssets\GlobalAssetRenderer::hook();
		}
		add_filter( 'kirki_utility_page_type_constant', array( $this, 'add_utility_page_type_constant' ) );
		add_filter( 'kirki_library_asset_preview_options', array( Renderers\Instance\ProductPriceInstance::class, 'preview_options' ), 10, 2 );
	}

	public function enqueue_assets() {
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$load_for = isset( $_GET['load_for'] ) ? sanitize_text_field( wp_unslash( $_GET['load_for'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'kirki' === $action && 'kirki-iframe' !== $load_for ) {
			wp_enqueue_script( 'kirki-ecommerce-elements-editor', plugin_dir_url( __FILE__ ) . 'assets/js/editor.min.js', array( 'kirki-editor' ), KIRKI_VERSION, true );
			wp_localize_script( 'kirki-ecommerce-elements-editor', 'wp_kirki_ecommerce', array(
				'ecommerceAssetBaseUrl' => plugin_dir_url( __FILE__ ) . 'assets',
				'restUrl'      => rest_url( 'kirki/ecommerce/v1/' ),
			) );
			add_action( 'wp_enqueue_scripts', function () {
				global $kirki_editor_assets;
				$kirki_editor_assets['scripts'][] = 'kirki-ecommerce-elements-editor';
			}, 50 );
		}
		if ( 'kirki' !== $action ) {
			wp_enqueue_script( 'kirki-ecommerce-elements-preview', plugin_dir_url( __FILE__ ) . 'assets/js/preview.min.js', array( 'kirki' ), KIRKI_VERSION, true );
			// Frontend CSS of the preview scripts (src/preview/styles/main.scss), present after a build.
			if ( file_exists( __DIR__ . '/assets/css/preview.min.css' ) ) {
				wp_enqueue_style( 'kirki-ecommerce-elements-preview', plugin_dir_url( __FILE__ ) . 'assets/css/preview.min.css', array(), KIRKI_VERSION );
			}
			wp_localize_script( 'kirki-ecommerce-elements-preview', 'wp_kirki_ecommerce', array(
				'restUrl'    => rest_url( 'kirki/ecommerce/v1/' ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'isLoggedIn' => is_user_logged_in(),
				'loginUrl'   => wp_login_url( home_url( add_query_arg( array() ) ) ),
			) );
		}
	}
	
	public function add_utility_page_type_constant( $constants ) {
		$constants['KIRKI_ECOM_PRODUCT_INDEX'] = 'kirki_ecommerce_product_index';
		$constants['KIRKI_ECOM_PRODUCT_DETAILS'] = 'kirki_ecommerce_product_details';
		$constants['KIRKI_ECOM_CART'] = 'kirki_ecommerce_cart';
		return $constants;
	}

	public function register_collection_sources( $sources ) {
		$sources[] = ProductCollection::class;
		$sources[] = CategoryCollection::class;
		$sources[] = BrandCollection::class;
		return $sources;
	}

	public function render_element( $html, $props ) {
		$generator = new ElementGenerator( $props );
		return $generator->generate( $html );
	}
}

/**
 * Development ecommerce asset provider. Its catalog is served by
 * Http\Controllers\LibraryAssetController (routes/api.php).
 */
class Provider {
	public function __construct() {
		add_filter( 'kirki_library_asset_sources', array( $this, 'register_source' ), 10, 2 );
	}

	/** @return array */
	public function register_source( $sources, array $args ) {
		if ( 'ecommerce' !== ( $args['library'] ?? '' ) ) {
			return $sources;
		}

		$sources[] = array(
			'id'       => 'kirki-ecommerce',
			'version'  => '0.1.0',
			'endpoint' => rest_url( 'kirki/ecommerce/v1/builder-assets' ),
		);

		return $sources;
	}
}

require __DIR__ . '/routes/api.php';

new EcommerceElements();
new Provider();
new TemplateInclude();

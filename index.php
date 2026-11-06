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
	}

	public function enqueue_assets() {
		$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$load_for = isset( $_GET['load_for'] ) ? sanitize_text_field( wp_unslash( $_GET['load_for'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'kirki' === $action && 'kirki-iframe' !== $load_for ) {
			wp_enqueue_script( 'kirki-ecommerce-elements-editor', plugin_dir_url( __FILE__ ) . 'assets/js/editor.min.js', array( 'kirki-editor' ), KIRKI_VERSION, true );
			wp_localize_script( 'kirki-ecommerce-elements-editor', 'wp_kirki_ecommerce', array(
				'prebuiltsUrl' => plugin_dir_url( __FILE__ ) . 'assets/prebuilts',
			) );
			add_action( 'wp_enqueue_scripts', function () {
				global $kirki_editor_assets;
				$kirki_editor_assets['scripts'][] = 'kirki-ecommerce-elements-editor';
			}, 50 );
		}
		if ( 'kirki' !== $action ) {
			wp_enqueue_script( 'kirki-ecommerce-elements-preview', plugin_dir_url( __FILE__ ) . 'assets/js/preview.min.js', array( 'kirki' ), KIRKI_VERSION, true );
		}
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
 * Development ecommerce asset provider.
 *
 * The provider lives alongside ecommerce elements so this module has one
 * entry point for both the Insert-panel elements and the asset catalog.
 */
class Provider {
	/** @var string */
	private $path;

	/** @var string */
	private $url;

	public function __construct() {
		$this->path = plugin_dir_path( __FILE__ ) . 'assets/presets/';
		$this->url  = plugin_dir_url( __FILE__ );

		add_filter( 'kirki_library_asset_sources', array( $this, 'register_source' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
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

	/** @return void */
	public function register_routes() {
		register_rest_route(
			'kirki/ecommerce/v1',
			'/builder-assets',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'catalog' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** @return \WP_REST_Response */
	public function catalog() {
		$manifest = $this->read_json_file( 'index.json' );
		$assets   = array();

		foreach ( ( $manifest['assets'] ?? array() ) as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['id'] ) ) {
				continue;
			}

			foreach ( $this->variants( $asset ) as $variant ) {
				$template = $this->read_json_file( $this->safe_relative_path( $variant['template'] ?? '' ) );
				if ( empty( $template ) ) {
					continue;
				}

				$metadata             = is_array( $asset['metadata'] ?? null ) ? $asset['metadata'] : array();
				$metadata['category'] = $asset['category'] ?? array();
				$assets[]             = array(
					'id'                       => $asset['id'],
					'version'                  => $asset['version'] ?? '',
					'asset_title'              => $asset['title'] ?? '',
					'asset_visibility'         => array_key_exists( 'visibility', $asset ) && empty( $asset['visibility'] ) ? 'hidden' : 'visible',
					'asset_variant_id'         => $variant['id'] ?? '',
					'is_asset_variant_default' => ! empty( $variant['isDefault'] ),
					'asset_variant_title'      => $variant['title'] ?? '',
					'type'                     => $asset['type'] ?? '',
					'template'                 => $template,
					'metadata'                 => $metadata,
				);
			}
		}

		return rest_ensure_response(
			array(
				'version' => $manifest['version'] ?? '0.1.0',
				'assets'  => $assets,
			)
		);
	}

	/** @return array */
	private function read_json_file( string $relative_path ) {
		$path = $this->path . $this->safe_relative_path( $relative_path );
		if ( ! is_readable( $path ) ) {
			return array();
		}

		$data = json_decode( (string) file_get_contents( $path ), true );

		return is_array( $data ) ? $data : array();
	}

	/** @return string */
	private function safe_relative_path( string $path ) {
		$path = ltrim( str_replace( '\\', '/', $path ), '/' );

		if ( '' === $path || false !== strpos( $path, '../' ) ) {
			return '';
		}

		return $path;
	}

	/** @return array */
	private function variants( array $asset ) {
		if ( is_array( $asset['variants'] ?? null ) ) {
			return $asset['variants'];
		}

		return array(
			array(
				'id'        => $asset['id'] . '-base',
				'title'     => $asset['title'] ?? '',
				'template'  => $asset['template'] ?? '',
				'isDefault' => true,
			),
		);
	}
}

new EcommerceElements();
new Provider();

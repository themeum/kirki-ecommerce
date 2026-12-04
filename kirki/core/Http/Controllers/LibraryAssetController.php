<?php
/** Serves the ecommerce library asset catalog to Kirki's library sync. */
namespace Kirki\EcommerceElements\Http\Controllers;

use Kirki\Ecommerce\Framework\Http\Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LibraryAssetController {
	/** @var string */
	private $path;

	public function __construct() {
		$this->path = KIRKI_ECOM_ELEMENTS_PATH . 'assets/presets/';
	}

	/**
	 * GET /builder-assets: one record per variant of every asset in assets/presets/index.json.
	 * Variants with a missing or unsafe template path are skipped.
	 *
	 * @param Request $request Unused; the plugin's router passes one to every action.
	 * @return array
	 */
	public function catalog( Request $request ) {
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

		return array(
			'version'   => $manifest['version'] ?? '0.1.0',
			'assets'    => $assets,
			'variables' => $this->variable_catalog(),
		);
	}

	/**
	 * Flatten the grouped authoring file into the provider payload. Kirki core validates each variable.
	 *
	 * @return array
	 */
	private function variable_catalog() {
		$groups    = $this->read_json_file( 'variables/variables.json' )['variables'] ?? array();
		$variables = array();

		foreach ( (array) $groups as $type => $group ) {
			foreach ( (array) $group as $variable ) {
				$variables[] = array_merge( (array) $variable, array( 'type' => $type ) );
			}
		}

		return $variables;
	}

	/** @return array */
	private function read_json_file( string $relative_path ) {
		$path = $this->path . $this->safe_relative_path( $relative_path );
		if ( ! is_readable( $path ) || ! is_file( $path ) ) {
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

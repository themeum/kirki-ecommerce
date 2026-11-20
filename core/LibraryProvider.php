<?php
/** Registers the kirki-ecommerce library asset source (kirki_library_asset_sources). */
namespace Kirki\EcommerceElements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Development ecommerce asset provider. Its catalog is served by
 * Http\Controllers\LibraryAssetController (routes/api.php).
 */
class LibraryProvider {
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

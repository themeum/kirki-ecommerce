<?php
/** Reading the settings of the gallery an element sits in. */
namespace Kirki\EcommerceElements\Renderers\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts of a gallery are nested a few levels under it (main image -> row -> gallery), so a
 * renderer that has to know what the gallery asked for walks up rather than reading its parent.
 */
trait ReadsGallerySettings {
	private const GALLERY_ELEMENT = 'kirki-ecom-items';
	private const GALLERY_TYPE    = 'gallery';

	/**
	 * @param array $elements All elements of this render, by id.
	 * @return array The gallery's properties.settings, array() outside a gallery.
	 */
	protected function gallery_settings( array $elements ): array {
		$id = (string) ( $this->element['parentId'] ?? '' );

		while ( '' !== $id && isset( $elements[ $id ] ) ) {
			$element = $elements[ $id ];

			if ( self::GALLERY_ELEMENT === ( $element['name'] ?? '' )
				&& self::GALLERY_TYPE === ( $element['properties']['type'] ?? '' ) ) {
				$settings = $element['properties']['settings'] ?? array();
				return is_array( $settings ) ? $settings : array();
			}

			$id = (string) ( $element['parentId'] ?? '' );
		}

		return array();
	}
}

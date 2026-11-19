<?php
/** Gallery indicator: kirki-ecom-meta with type "gallery-indicator". */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GalleryIndicatorMeta extends EcomMeta {
	private const ITEMS_ELEMENT = 'kirki-ecom-items';
	private const GALLERY_TYPE  = 'gallery';
	private const NONE          = 'none';

	public function render( array $props ): string {
		if ( self::NONE === $this->chosen_icon( $props['elements'] ?? array() ) ) {
			return '';
		}

		return parent::render( $props );
	}


	private function chosen_icon( array $elements ): string {
		$id = (string) ( $this->element['parentId'] ?? '' );

		while ( '' !== $id && isset( $elements[ $id ] ) ) {
			$element = $elements[ $id ];

			if ( self::ITEMS_ELEMENT === ( $element['name'] ?? '' )
				&& self::GALLERY_TYPE === ( $element['properties']['type'] ?? '' ) ) {
				return (string) ( $element['properties']['settings']['indicatorIconName'] ?? '' );
			}

			$id = (string) ( $element['parentId'] ?? '' );
		}

		return '';
	}
}
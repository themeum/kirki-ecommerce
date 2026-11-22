<?php
/** Gallery arrows: kirki-ecom-action with type "previous-image" or "next-image". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GalleryArrowAction extends EcomAction {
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
				return (string) ( $element['properties']['settings']['arrowIconName'] ?? '' );
			}

			$id = (string) ( $element['parentId'] ?? '' );
		}

		return '';
	}
}
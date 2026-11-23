<?php
/** Gallery arrows: kirki-ecom-action with type "previous-image" or "next-image". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GalleryArrowAction extends EcomAction {
	private const NONE = 'none';

	public function render( array $props ): string {
		$settings = $props['options']['kirki_ecommerce_gallery'] ?? array();

		if ( self::NONE === ( $settings['arrowIconName'] ?? '' ) ) {
			return '';
		}

		return parent::render( $props );
	}
}

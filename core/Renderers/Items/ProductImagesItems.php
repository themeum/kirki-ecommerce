<?php
/** The gallery's thumbnail strip: kirki-ecom-items with type "product-images". */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Strip type of 'none' takes the strip away and leaves the gallery with just its main image.
 */
class ProductImagesItems extends EcomItems {
	private const NONE = 'none';

	public function render( array $props ): string {
		$settings = $props['options']['kirki_ecommerce_gallery'] ?? array();

		if ( self::NONE === ( $settings['stripType'] ?? '' ) ) {
			return '';
		}

		return parent::render( $props );
	}
}

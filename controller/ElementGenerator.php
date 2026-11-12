<?php
/** Frontend rendering for ecommerce elements. */
namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\GlobalAssets\ShopperData;
use Kirki\EcommerceElements\Renderers\Actions\ActionFactory;
use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\ItemsFactory;
use Kirki\EcommerceElements\Renderers\Meta\MetaFactory;
use Kirki\EcommerceElements\Renderers\Wrapper\WrapperFactory;
use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kirki calls this for every element whose source is KirkiEcommerce. Ecommerce library instances
 * render their accepted asset; action elements use a factory selected by properties.type.
 * New kind (kirki-ecom-meta, kirki-ecom-item, ...): add a case calling its factory.
 */
class ElementGenerator {
	use RendersLibraryAsset;

	private $props;

	public function __construct( $props ) {
		$this->props = $props;
	}

	/**
	 * @param string|false $html Kirki's HTML so far, kept for elements without a factory.
	 */
	public function generate( $html ) {
		$element    = $this->props['element'] ?? array();
		$properties = $element['properties'] ?? array();

		if (
			'instance' === ( $element['name'] ?? '' )
			&& 'ecommerce' === ( $properties['library'] ?? '' )
			&& ! empty( $properties['assetId'] )
		) {
			return $this->render_library_asset( $properties, $this->instance_options( $properties ) );
		}

		switch ( $element['name'] ?? '' ) {
			case 'kirki-ecom-action':
				return ActionFactory::make( $element )->render( $this->props );
			case 'kirki-ecom-item':
				return ItemFactory::make( $element )->render( $this->props );
			case 'kirki-ecom-items':
				return ItemsFactory::make( $element )->render( $this->props );
			case 'kirki-ecom-meta':
				return MetaFactory::make( $element )->render( $this->props );
			case 'kirki-ecom-wrapper':
				return WrapperFactory::make( $element )->render( $this->props );
			default:
				return $html;
		}
	}

	/**
	 * Render options for an instance. An add-to-wishlist instance shows its remove-from-wishlist
	 * state when the product is already in the visitor's wishlist.
	 */
	private function instance_options( array $properties ): array {
		$options = $this->props['options'] ?? array();

		if ( 'add-to-wishlist' !== $properties['assetId'] || ! empty( $options['assetState'] ) ) {
			return $options;
		}

		$variant_id = (int) ( $options['kirki_ecommerce_product']['default_variant_id'] ?? 0 );
		if ( $variant_id && in_array( $variant_id, ShopperData::wishlisted_variant_ids(), true ) ) {
			$options['assetState'] = 'remove-from-wishlist';
		}

		return $options;
	}
}

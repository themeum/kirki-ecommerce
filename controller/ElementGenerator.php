<?php
/** Frontend rendering for ecommerce elements. */
namespace Kirki\EcommerceElements;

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
			return $this->render_library_asset( $properties, $this->props['options'] ?? array() );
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
}

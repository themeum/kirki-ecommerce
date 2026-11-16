<?php
/** Frontend rendering for ecommerce elements. */
namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\GlobalAssets\ShopperData;
use Kirki\EcommerceElements\Renderers\Actions\ActionFactory;
use Kirki\EcommerceElements\Renderers\Instance\InstanceFactory;
use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\ItemsFactory;
use Kirki\EcommerceElements\Renderers\Meta\MetaFactory;
use Kirki\EcommerceElements\Renderers\Wrapper\WrapperFactory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kirki calls this for every element whose source is KirkiEcommerce. Ecommerce library instances
 * render their accepted asset (InstanceFactory, by assetId); the other kinds use a factory
 * selected by properties.type. New kind (kirki-ecom-meta, kirki-ecom-item, ...): add a case
 * calling its factory.
 */
class ElementGenerator {
	private $props;

	public function __construct( $props ) {
		$this->props = $props;
	}

	/**
	 * @param string|false $html Kirki's HTML so far, kept for elements without a factory.
	 */
	public function generate( $html ) {
		$element = $this->props['element'] ?? array();

		// InstanceFactory only registers assets whose template must render more than once. Kirki's
		// `states` element renders just the child matching assetState, so no element inside the
		// template can output its other states. Add to cart (in-stock / out-of-stock) and Quantity
		// stepper (default / information) need every state on the page for the preview scripts to
		// switch between, so their instance renders the template once per state. An asset gets an
		// entry there only when it needs that, e.g. a gallery with loading or zoom states.
		if ( InstanceFactory::handles( $element ) ) {
			return InstanceFactory::make( $element )->render( $this->props );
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

<?php
/** Frontend rendering for ecommerce elements. */
namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Renderers\Actions\ActionFactory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kirki calls this for every element whose source is KirkiEcommerce. The element name picks the
 * factory, the factory picks the renderer by properties.type.
 * New kind (kirki-ecom-meta, kirki-ecom-item, ...): add a case calling its factory.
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

		switch ( $element['name'] ?? '' ) {
			case 'kirki-ecom-action':
				return ActionFactory::make( $element )->render( $this->props );
			default:
				return $html;
		}
	}
}

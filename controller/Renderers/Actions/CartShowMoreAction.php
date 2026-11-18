<?php
/** "Show more" in a cart wrapper: loads the next page of cart lines. */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Wrapper\CartWrapper;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** data-next-page for cartWrapper.js; hidden without pagination or when every cart line already shows. */
class CartShowMoreAction extends EcomAction {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		if ( ! isset( $options['kirki_ecommerce_cart'] ) ) {
			return;
		}

		if ( empty( $options[ CartWrapper::PAGINATION ] ) || 0 === CartWrapper::hidden_count( $options ) ) {
			$tags->set_attribute( 'data-element_hide', 'true' );
			return;
		}

		$tags->set_attribute( 'data-next-page', (string) ( $options[ CartWrapper::PAGE ] + 1 ) );
	}
}

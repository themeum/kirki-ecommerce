<?php
/** Wishlist action: kirki-ecom-action with type "add-to-wishlist". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Renders the wishlist button with an accessible name for its icon. */
class AddToWishlistAction extends EcomAction {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		if ( ! $tags->get_attribute( 'aria-label' ) ) {
			$tags->set_attribute( 'aria-label', __( 'Add to wishlist', 'kirki' ) );
		}
	}
}

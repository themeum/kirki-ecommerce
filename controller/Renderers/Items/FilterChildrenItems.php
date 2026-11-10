<?php
/** Slot for the sub options of a filter item (e.g. subcategories). */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lives inside the item asset. Renders its own container with a marker instead of its
 * children; FilterItems puts the sub options there. The children in the template are only
 * a design placeholder.
 */
class FilterChildrenItems extends EcomItems {
	public function render( array $props ): string {
		return $this->replace_inner_html( parent::render( $props ), FilterItems::CHILDREN_MARKER );
	}
}

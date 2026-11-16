<?php
/** List variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantListItem extends VariantValueItem {
	protected function style( string $state, int $value_id, string $color ): string {
		return 'default' === $state && $value_id > 0 ? 'border:1px solid #dedede;' : '';
	}
}

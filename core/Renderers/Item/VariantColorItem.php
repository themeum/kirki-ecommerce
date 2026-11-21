<?php
/** Color variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantColorItem extends VariantValueItem {
	protected function style( string $state, int $value_id, string $color ): string {
		return '' !== $color ? 'background-color:' . $color . ';' : '';
	}
}

<?php
/** Color variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantColorItem extends VariantValueItem {
	protected function style( string $state, int $value_id, string $color ): string {
		if ( '' === $color ) {
			return '';
		}

		$style = 'background-color:' . $color . ';border-color:' . $color . ';';
		if ( 'active' !== $state ) {
			$style .= 'box-shadow:none;';
		}

		return $style;
	}
}

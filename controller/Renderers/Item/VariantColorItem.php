<?php
/** Color variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantColorItem extends VariantValueItem {
	protected function style( string $state, int $value_id, string $color ): string {
		$style = '';
		if ( '' !== $color ) {
			$style .= 'background-color:' . $color . ';border-color:' . $color . ';';
		}
		if ( 'active' !== $state ) {
			$style .= 'box-shadow:none;';
		}
		if ( 'disabled' === $state ) {
			$style .= 'opacity:0.4;cursor:not-allowed;background-image:linear-gradient(135deg,transparent 47%,#D1D5DB 48%,#D1D5DB 52%,transparent 53%);';
		}

		return $style;
	}
}

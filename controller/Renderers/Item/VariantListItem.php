<?php
/** List variant item renderer. */
namespace Kirki\EcommerceElements\Renderers\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantListItem extends VariantValueItem {
	protected function style( string $state, int $value_id, string $color ): string {
		$style = 'default' === $state && $value_id > 0 ? 'border:1px solid #dedede;' : '';
		if ( 'disabled' === $state ) {
			$style .= 'border:1px solid #dedede;opacity:0.4;cursor:not-allowed;background-image:linear-gradient(135deg,transparent 47%,#D1D5DB 48%,#D1D5DB 52%,transparent 53%);';
		}

		return $style;
	}
}

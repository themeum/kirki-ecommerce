<?php
/** Product attribute name, e.g. "Color:": kirki-ecom-meta with type "variant-name". */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VariantNameMeta extends EcomMeta {
	protected function value( array $options ): ?string {
		$name = $options['kirki_ecommerce_attribute']['name'] ?? null;

		return null === $name ? null : $name . ':';
	}
}

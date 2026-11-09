<?php
/** Picks the renderer of a kirki-ecom-items element by its type. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemsFactory {
	private const ITEMS = array(
		'variant-group' => EcomItems::class,
		'variants'      => VariantsItems::class,
	);

	public static function make( array $element ): EcomItems {
		$type  = (string) ( $element['properties']['type'] ?? '' );
		$class = self::ITEMS[ $type ] ?? EcomItems::class;

		return new $class( $element );
	}
}

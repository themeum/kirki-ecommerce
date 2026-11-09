<?php
/** Picks the renderer of a kirki-ecom-action element by its type. */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ActionFactory {
	/**
	 * properties.type => renderer. New type: add a class extending EcomAction and list it here.
	 * Types not listed render with EcomAction.
	 */
	private const ACTIONS = array(
		'filter'          => FilterAction::class,
		'add-to-cart'     => AddToCartAction::class,
		'add-to-wishlist' => AddToWishlistAction::class,
		'quick-view'      => QuickViewAction::class,
	);

	public static function make( array $element ): EcomAction {
		$type  = (string) ( $element['properties']['type'] ?? '' );
		$class = self::ACTIONS[ $type ] ?? EcomAction::class;

		return new $class( $element );
	}
}

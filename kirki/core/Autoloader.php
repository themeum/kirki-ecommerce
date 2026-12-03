<?php
/** Class loader of the ecommerce module. */
namespace Kirki\EcommerceElements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PSR-4: Kirki\EcommerceElements\Renderers\Actions\EcomAction => core/Renderers/Actions/EcomAction.php.
 * Own loader, not Kirki's composer: this module ships outside the Kirki plugin.
 */
class Autoloader {
	public static function register() {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/** @param string $class */
	public static function load( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
}

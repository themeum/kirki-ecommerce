<?php
/** Small Laravel-style REST router for the ecommerce module. */
namespace Kirki\EcommerceElements\Http;

use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects the routes from routes/api.php and registers them with WordPress on rest_api_init.
 * It depends only on WordPress, so the module keeps working outside the Kirki plugin.
 *
 *   Route::set_namespace( KIRKI_ECOM_ELEMENTS_REST_NAMESPACE );
 *   Route::get( '/filters/render', array( FilterController::class, 'render' ) );
 *
 * The controller is created per request and its method receives the WP_REST_Request.
 * Whatever it returns goes through rest_ensure_response(). The optional third argument is a
 * permission callback; routes are public without it.
 */
class Route {
	/** @var string */
	private static $namespace = '';

	/** @var array[] */
	private static $routes = array();

	/** @var bool */
	private static $hooked = false;

	public static function set_namespace( string $namespace ) {
		self::$namespace = trim( $namespace, '/' );
	}

	public static function get( string $path, array $action, $permission = null ) {
		self::add( 'GET', $path, $action, $permission );
	}

	public static function post( string $path, array $action, $permission = null ) {
		self::add( 'POST', $path, $action, $permission );
	}

	private static function add( string $method, string $path, array $action, $permission ) {
		self::$routes[] = array(
			'namespace'  => self::$namespace,
			'method'     => $method,
			'path'       => '/' . ltrim( $path, '/' ),
			'action'     => $action,
			'permission' => $permission ? $permission : '__return_true',
		);

		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'rest_api_init', array( self::class, 'register' ) );
		}
	}

	/** @return void */
	public static function register() {
		foreach ( self::$routes as $route ) {
			register_rest_route(
				$route['namespace'],
				$route['path'],
				array(
					'methods'             => $route['method'],
					'permission_callback' => $route['permission'],
					'callback'            => function ( WP_REST_Request $request ) use ( $route ) {
						list( $class, $method ) = $route['action'];

						return rest_ensure_response( ( new $class() )->$method( $request ) );
					},
				)
			);
		}
	}
}

<?php
/** Ecommerce module: elements, kirki-ecommerce library provider, store page rendering. */
namespace Kirki\EcommerceElements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KIRKI_ECOM_ELEMENTS_PATH', __DIR__ . '/' );
define( 'KIRKI_ECOM_ELEMENTS_URL', plugin_dir_url( __FILE__ ) );
define( 'KIRKI_ECOM_ELEMENTS_REST_NAMESPACE', 'kirki/ecommerce/v1' );

require __DIR__ . '/core/Autoloader.php';
Autoloader::register();

require __DIR__ . '/routes/api.php';

Hooks::register();  

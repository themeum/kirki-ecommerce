<?php
/** REST routes of the ecommerce module: /wp-json/kirki/ecommerce/v1/... */

use Kirki\EcommerceElements\Http\Route;
use Kirki\EcommerceElements\Http\Controllers\FilterController;
use Kirki\EcommerceElements\Http\Controllers\LibraryAssetController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Route::set_namespace( 'kirki/ecommerce/v1' );

Route::get( '/builder-assets', array( LibraryAssetController::class, 'catalog' ) );
Route::get( '/filters/render', array( FilterController::class, 'render' ) );

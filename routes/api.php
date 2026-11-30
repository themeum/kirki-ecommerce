<?php
/** REST routes of the ecommerce module: /wp-json/kirki/ecommerce/v1/... */

use Kirki\EcommerceElements\Http\Route;
use Kirki\EcommerceElements\Http\Controllers\FilterController;
use Kirki\EcommerceElements\Http\Controllers\GlobalAssetController;
use Kirki\EcommerceElements\Http\Controllers\LibraryAssetController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Route::set_namespace( KIRKI_ECOM_ELEMENTS_REST_NAMESPACE );

Route::get( '/builder-assets', array( LibraryAssetController::class, 'catalog' ) );
Route::get( '/filters/render', array( FilterController::class, 'render' ) );
Route::get( '/filters/count', array( FilterController::class, 'count' ) );
Route::post( '/filters/render-batch', array( FilterController::class, 'render_batch' ) );
Route::get( '/global-assets/(?P<asset>[a-z0-9-]+)', array( GlobalAssetController::class, 'show' ) );

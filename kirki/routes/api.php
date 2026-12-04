<?php
/**
 * REST routes of the Kirki builder module: /wp-json/kirki/ecommerce/v1/...
 * Loaded by the plugin's router (bootstrap/app.php), after routes/api.php, so they share its namespace.
 * bootstrap/app.php adds this file only when Kirki is active.
 * Public routes: no middleware.
 */

use Kirki\Ecommerce\Framework\Route;
use Kirki\EcommerceElements\Http\Controllers\FilterController;
use Kirki\EcommerceElements\Http\Controllers\GlobalAssetController;
use Kirki\EcommerceElements\Http\Controllers\LibraryAssetController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Route::get( '/builder-assets', array( LibraryAssetController::class, 'catalog' ) );
Route::get( '/filters/render', array( FilterController::class, 'render' ) );
Route::get( '/filters/count', array( FilterController::class, 'count' ) );
Route::post( '/filters/render-batch', array( FilterController::class, 'render_batch' ) );
Route::get( '/global-assets/{asset}', array( GlobalAssetController::class, 'show' ) );

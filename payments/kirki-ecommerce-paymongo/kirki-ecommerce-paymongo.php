<?php

/**
 * Plugin Name:       Kirki eCommerce PayMongo
 * Description:       PayMongo payment gateway for Kirki eCommerce.
 * Version:           1.0.2
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-paymongo
 * Requires Plugins:  kirki-ecommerce
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Paymongo;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_paymongo_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_paymongo_register_payment_provider');

/**
 * Register the PayMongo payment provider with kirki-ecommerce.
 *
 * @return void
 */
function kirki_ecommerce_paymongo_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }
    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Paymongo::class] = new Paymongo();

        return $providers;
    });
}

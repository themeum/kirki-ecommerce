<?php

/**
 * Plugin Name:       Kirki eCommerce 2Checkout(Verifone)
 * Description:       2Checkout(Verifone) payment gateway for Kirki eCommerce.
 * Version:           1.0.2
 * Order:             70
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-twocheckout
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.1.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Twocheckout;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_twocheckout_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_twocheckout_register_payment_provider');

/**
 * Register the 2Checkout payment provider with kirki-ecommerce.
 *
 * @return void
 */
function kirki_ecommerce_twocheckout_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }
    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Twocheckout::class] = new Twocheckout();

        return $providers;
    });
}

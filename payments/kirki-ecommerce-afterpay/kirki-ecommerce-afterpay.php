<?php

/**
 * Plugin Name:       Kirki Afterpay / Clearpay
 * Plugin URI:        https://kirki.com/
 * Description:       Afterpay, Clearpay and Cash App Afterpay payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             140
 * Author:            Kirki
 * Author URI:        https://kirki.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-afterpay
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Afterpay;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_afterpay_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_afterpay_register_payment_provider');

/**
 * Register the Afterpay payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_afterpay_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Afterpay::class] = new Afterpay();

        return $providers;
    });
}

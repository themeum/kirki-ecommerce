<?php

/**
 * Plugin Name:       Kirki eCommerce Clearpay
 * Plugin URI:        https://kirki.com/
 * Description:       Clearpay payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             150
 * Author:            Kirki
 * Author URI:        https://kirki.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-clearpay
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Clearpay;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_clearpay_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_clearpay_register_payment_provider');

/**
 * Register the Clearpay payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_clearpay_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Clearpay::class] = new Clearpay();

        return $providers;
    });
}

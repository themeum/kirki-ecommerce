<?php

/**
 * Plugin Name:       Kirki eCommerce Global Payments
 * Description:       Global Payments payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             230
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-global-payments
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Globalpayments;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_global_payments_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_global_payments_register_payment_provider');

/**
 * Register the Global Payments payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_ecommerce_global_payments_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Globalpayments::class] = new Globalpayments();

        return $providers;
    });
}

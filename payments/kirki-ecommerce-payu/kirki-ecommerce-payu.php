<?php

/**
 * Plugin Name:       Kirki eCommerce PayU
 * Description:       PayU GPO Europe payment gateway for Kirki eCommerce.
 * Version:           1.0.2
 * Order:             80
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-payu
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.1.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Payu;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_payu_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_payu_register_payment_provider');

/**
 * Register the PayU payment provider with kirki-ecommerce.
 *
 * @return void
 */
function kirki_ecommerce_payu_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }
    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Payu::class] = new Payu();

        return $providers;
    });
}

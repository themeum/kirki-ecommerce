<?php

/**
 * Plugin Name:       Kirki eCommerce Amazon Pay
 * Plugin URI:        https://kirki.com/
 * Description:       Amazon Pay payment gateway for Kirki eCommerce.
 * Version:           1.0.1
 * Order:             130
 * Author:            Kirki
 * Author URI:        https://kirki.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-amazon-pay
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Amazonpay;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_amazon_pay_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_amazon_pay_register_payment_provider');

/**
 * Register the Amazon Pay payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_ecommerce_amazon_pay_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Amazonpay::class] = new Amazonpay();

        return $providers;
    });
}

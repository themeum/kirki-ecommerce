<?php

/**
 * Plugin Name:       Kirki eCommerce Stripe
 * Description:       Stripe payment gateway for Kirki eCommerce.
 * Version:           1.0.2
 * Order:             10
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-stripe
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.1.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Stripe;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_stripe_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_stripe_register_payment_provider');

function kirki_ecommerce_stripe_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }
    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Stripe::class] = new Stripe();

        return $providers;
    });
}

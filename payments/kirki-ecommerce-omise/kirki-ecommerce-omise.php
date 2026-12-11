<?php

/**
 * Plugin Name:       Kirki eCommerce Omise
 * Description:       Omise payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             160
 * Author:            Themeum
 * Author URI:        https://www.themeum.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-omise
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Omise;
use Kirki\Ecommerce\Payments\OmiseMethodProvider;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_omise_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_omise_register_payment_provider');

/**
 * Register the Omise payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_ecommerce_omise_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $omise = new Omise();
        $providers[Omise::class] = $omise;

        return array_merge($providers, OmiseMethodProvider::registrable($omise->settings()));
    });
}

<?php

/**
 * Plugin Name:       Kirki eCommerce Mercado Pago
 * Description:       Mercado Pago payment gateway for Kirki eCommerce.
 * Version:           1.0.1
 * Order:             170
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-mercado-pago
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: 1.0.1
 */

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\Payments\Mercadopago;

defined('ABSPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

add_action('plugins_loaded', 'kirki_ecommerce_mercado_pago_register_payment_provider');
register_activation_hook(__FILE__, 'kirki_ecommerce_mercado_pago_register_payment_provider');

/**
 * Register the Mercado Pago payment provider with Kirki eCommerce.
 *
 * @return void
 */
function kirki_ecommerce_mercado_pago_register_payment_provider()
{
    if (!class_exists(DevHookNames::class)) {
        return;
    }

    add_filter(DevHookNames::PAYMENT_PROVIDERS, function ($providers) {
        $providers[Mercadopago::class] = new Mercadopago();

        return $providers;
    });
}

<?php

namespace Kirki\Ecommerce\App\Payment\Facades;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Facade;
use Kirki\Ecommerce\App\Payment\PaymentManager;

/**
 * Facade for the payment manager.
 *
 * @since 1.0.0
 *
 * @method static void init_registry()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] bundled_providers()
 * @method static string[] removed_provider_ids()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_all_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_online_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_offline_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_available_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_available_online_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_available_offline_providers()
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] get_checkout_providers(string $currency)
 * @method static string[] get_alternative_currencies(string $currency, array $active_codes)
 * @method static string|null get_currency_unavailable_notice(string $currency, array $active_codes)
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider|null get_provider($id)
 * @method static array<string, mixed>|null build_snapshot($id)
 * @method static \Kirki\Ecommerce\App\Payment\PaymentProvider[] order_providers(array $providers)
 *
 * @see \Kirki\Ecommerce\App\Payment\PaymentManager
 */
class Payment extends Facade
{
    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public static function get_accessor()
    {
        return PaymentManager::class;
    }
}

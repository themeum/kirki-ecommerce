<?php

namespace Kirki\Ecommerce\App\Payment;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Payment\Providers\PayPal;
use Kirki\Ecommerce\Framework\Wordpress\FilterHook;

use function Kirki\Ecommerce\App\settings;
use function Kirki\Ecommerce\Framework\collection;

defined('ABSPATH') || exit;

/**
 * Registry of the available payment providers.
 *
 * Holds the offline providers from settings, PayPal, and any providers
 * added through the payment providers filter, keyed by provider ID.
 *
 * @since 1.0.0
 */
class PaymentManager
{
    /**
     * The most currencies that the checkout message suggests.
     */
    const MAX_ALTERNATIVE_CURRENCIES = 3;

    /** @var array<string, PaymentProvider> */
    protected $providers_registry = [];

    /**
     * Create the manager and populate the provider registry.
     *
     * @since 1.0.0
     */
    public function __construct()
    {
        $this->init_registry();
    }

    /**
     * Populate the registry with the offline providers and PayPal.
     *
     * The list passes through the payment providers filter so extensions can
     * add or remove providers. A bundled provider that the merchant removed is
     * left out. The registry is rebuilt from empty on each call.
     *
     * @since 1.0.0
     * @since 1.0.4 Leaves out removed bundled providers and rebuilds from empty.
     *
     * @return void
     */
    public function init_registry()
    {
        $removed = $this->removed_provider_ids();
        $bundled = array_filter(
            $this->bundled_providers(),
            fn($provider) => !in_array($provider->id(), $removed, true)
        );

        $providers = FilterHook::apply(
            DevHookNames::PAYMENT_PROVIDERS,
            array_merge(
                OfflinePaymentFactory::make(),
                array_values($bundled)
            ),
        );

        $this->providers_registry = [];

        foreach ($providers as $provider) {
            $this->providers_registry[$provider->id()] = $provider;
        }
    }

    /**
     * Get the online providers that ship with this plugin, removed or not.
     *
     * @since 1.0.4
     *
     * @return PaymentProvider[]
     */
    public function bundled_providers()
    {
        return [new PayPal()];
    }

    /**
     * Get the IDs of the bundled providers that the merchant removed.
     *
     * @since 1.0.4
     *
     * @return string[]
     */
    public function removed_provider_ids()
    {
        $removed = settings(OptionKeys::PAYMENT_SETTINGS)->get('removed_providers');

        return is_array($removed) ? array_values(array_filter($removed, 'is_string')) : [];
    }

    /**
     * Get every registered provider.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_all_providers()
    {
        return $this->ordered_providers()->all();
    }

    /**
     * Sort providers by the merchant-defined order.
     *
     * Providers listed in the stored `methods_order` come first, in that order.
     * The rest follow in their given order. Stored IDs that match no provider
     * are ignored.
     *
     * @since 1.0.0
     *
     * @param PaymentProvider[] $providers Providers to sort.
     * @return PaymentProvider[]
     */
    public function order_providers(array $providers)
    {
        $providers_by_id = [];

        foreach ($providers as $provider) {
            $providers_by_id[$provider->id()] = $provider;
        }

        $stored_order = settings(OptionKeys::PAYMENT_SETTINGS)->get('methods_order');
        $stored_order = is_array($stored_order) ? array_values($stored_order) : [];
        $ordered = [];

        foreach ($stored_order as $id) {
            if (is_string($id) && isset($providers_by_id[$id])) {
                $ordered[$id] = $providers_by_id[$id];
            }
        }

        return array_values($ordered + array_diff_key($providers_by_id, $ordered));
    }

    /**
     * Get the registry sorted by the merchant-defined order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Collections\Collection Collection of PaymentProvider.
     */
    protected function ordered_providers()
    {
        return collection($this->order_providers($this->providers_registry));
    }

    /**
     * Get the registered providers that are processed online.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_online_providers()
    {
        return $this->ordered_providers()->reject(fn($provider) => $provider->is_offline())->values()->all();
    }

    /**
     * Get the registered providers that are offline (manual) payment methods.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_offline_providers()
    {
        return $this->ordered_providers()->filter(fn($provider) => $provider->is_offline())->values()->all();
    }

    /**
     * Get the enabled providers.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_available_providers()
    {
        return $this->ordered_providers()->filter(fn($provider) => $provider->enabled())->values()->all();
    }

    /**
     * Get the enabled online providers.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_available_online_providers()
    {
        return $this->ordered_providers()->filter(fn($provider) => $provider->enabled() && !$provider->is_offline())->values()->all();
    }

    /**
     * Get the enabled offline providers.
     *
     * @since 1.0.0
     *
     * @return PaymentProvider[]
     */
    public function get_available_offline_providers()
    {
        return $this->ordered_providers()->filter(fn($provider) => $provider->enabled() && $provider->is_offline())->values()->to_array();
    }

    /**
     * Get the enabled providers that can accept a currency.
     *
     * @since 1.0.0
     *
     * @param string $currency Paying currency code.
     * @return PaymentProvider[]
     */
    public function get_checkout_providers(string $currency)
    {
        return array_values(array_filter(
            $this->get_available_providers(),
            fn($provider) => $provider->supports_currency($currency)
        ));
    }

    /**
     * Get the other active currencies that have an enabled provider.
     *
     * @since 1.0.0
     *
     * @param string   $currency     Paying currency code.
     * @param string[] $active_codes Active store currency codes, in the order to suggest them.
     * @return string[] At most MAX_ALTERNATIVE_CURRENCIES codes.
     */
    public function get_alternative_currencies(string $currency, array $active_codes)
    {
        $alternatives = [];

        foreach ($active_codes as $code) {
            if (strtoupper($code) === strtoupper($currency) || empty($this->get_checkout_providers($code))) {
                continue;
            }

            $alternatives[] = strtoupper($code);

            if (count($alternatives) === static::MAX_ALTERNATIVE_CURRENCIES) {
                break;
            }
        }

        return $alternatives;
    }

    /**
     * Get the checkout message for a currency that leaves no payment method.
     *
     * @since 1.0.0
     *
     * @param string   $currency     Paying currency code.
     * @param string[] $active_codes Active store currency codes, in the order to suggest them.
     * @return string|null Null when a provider can accept the currency, or when no provider is enabled.
     */
    public function get_currency_unavailable_notice(string $currency, array $active_codes)
    {
        if (empty($this->get_available_providers()) || !empty($this->get_checkout_providers($currency))) {
            return null;
        }

        $code = strtoupper($currency);
        $alternatives = $this->get_alternative_currencies($currency, $active_codes);

        switch (count($alternatives)) {
            case 0:
                /* translators: %s: currency code. */
                return sprintf(__('No payment method is available for %s.', 'kirki-ecommerce'), $code);
            case 1:
                /* translators: 1: paying currency code, 2: currency code to switch to. */
                return sprintf(__('No payment method is available for %1$s. Switch to %2$s to complete your order.', 'kirki-ecommerce'), $code, ...$alternatives);
            case 2:
                /* translators: 1: paying currency code, 2 and 3: currency codes to switch to. */
                return sprintf(__('No payment method is available for %1$s. Switch to %2$s or %3$s to complete your order.', 'kirki-ecommerce'), $code, ...$alternatives);
            default:
                /* translators: 1: paying currency code, 2, 3 and 4: currency codes to switch to. */
                return sprintf(__('No payment method is available for %1$s. Switch to %2$s, %3$s, or %4$s to complete your order.', 'kirki-ecommerce'), $code, ...$alternatives);
        }
    }

    /**
     * Get a provider by its ID.
     *
     * @since 1.0.0
     *
     * @param string $id Provider ID.
     * @return PaymentProvider|null Null when no provider is registered under the ID.
     */
    public function get_provider($id)
    {
        return $this->providers_registry[$id] ?? null;
    }

    /**
     * Build the provider snapshot stored in an order's payment metadata.
     *
     * @since 1.0.0
     *
     * @param string|null $id Provider ID.
     * @return array<string, mixed>|null Provider id, name, icon and offline flag; null when the provider is unknown.
     */
    public function build_snapshot($id)
    {
        $provider = empty($id) ? null : $this->get_provider($id);

        if (!$provider) {
            return null;
        }

        return [
            'payment_provider' => [
                'id' => $provider->id(),
                'name' => $provider->title(),
                'icon' => $provider->icon(),
                'is_offline' => $provider->is_offline(),
            ],
        ];
    }

    /**
     * Get the next payment step for an order from its payment provider.
     *
     * @since 1.0.0
     *
     * @param Order $order Order.
     * @return PaymentActionDTO|null Null when the order's provider is not registered.
     */
    public function pay(Order $order)
    {
        $gateway = $this->get_provider($order->payment_provider);

        if (!$gateway) {
            return null;
        }

        return $gateway->pay($order);
    }
}

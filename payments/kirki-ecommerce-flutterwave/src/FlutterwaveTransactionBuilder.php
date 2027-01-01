<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Flutterwave hosted payment payload for a store order.
 *
 * Flutterwave takes amounts in major units, at the scale of the currency.
 */
class FlutterwaveTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the payload for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Build the create-payment payload.
     *
     * @param string $reference    The attempt reference.
     * @param string $redirect_url The URL that Flutterwave opens after the payment page.
     * @return array<string, mixed>
     */
    public function build_payment(string $reference, string $redirect_url): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        return [
            'tx_ref' => $reference,
            'amount' => (string) Money::from_minor((int) $this->order->invoiced_total, $currency)->getAmount(),
            'currency' => $currency,
            'redirect_url' => $redirect_url,
            'customer' => $this->customer(),
            'meta' => ['order_uuid' => (string) $this->order->uuid],
        ];
    }

    /**
     * Build the customer, from the billing address, then the shipping address, then the customer.
     *
     * @return array<string, string>
     */
    protected function customer(): array
    {
        $customer = [
            'email' => $this->first_value(['billing_email', 'shipping_email', 'customer_email']),
            'name' => $this->full_name(),
            'phonenumber' => $this->first_value(['billing_phone', 'shipping_phone', 'customer_phone']),
        ];

        return array_filter($customer, fn($value) => $value !== '');
    }

    /**
     * Get the first full name of the billing address, the shipping address, or the customer.
     *
     * @return string
     */
    protected function full_name(): string
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $name = trim($this->first_value([$prefix . '_first_name']) . ' ' . $this->first_value([$prefix . '_last_name']));

            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * Get the first order attribute that has a value.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function first_value(array $attributes): string
    {
        foreach ($attributes as $attribute) {
            $value = trim((string) $this->order->{$attribute});

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

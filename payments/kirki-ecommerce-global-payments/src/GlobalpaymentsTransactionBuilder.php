<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\CountryData;

defined('ABSPATH') || exit;

/**
 * Builds Global Payments payloads from an order. Amounts are minor units, as a string.
 */
class GlobalpaymentsTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * @return string
     */
    public function amount(): string
    {
        return (string) (int) $this->order->invoiced_total;
    }

    /**
     * @return string
     */
    public function currency(): string
    {
        return strtoupper((string) $this->order->currency_code);
    }

    /**
     * Get the merchant account country, or the customer country when none is set.
     *
     * @param string $account_country
     * @return string
     */
    public function country(string $account_country): string
    {
        return strtoupper($account_country !== '' ? $account_country : $this->first_value(['billing_country', 'shipping_country', 'customer_country']));
    }

    /**
     * Build the hosted payment page link.
     *
     * @param string                $attempt
     * @param string                $account_name
     * @param string                $account_country
     * @param array<string, string> $urls            The return_url, status_url and cancel_url.
     * @return array<string, mixed>
     */
    public function link_payload(string $attempt, string $account_name, string $account_country, array $urls): array
    {
        /* translators: %s: order number. */
        $name = sprintf(__('Order %s', 'kirki-ecommerce-global-payments'), (string) $this->order->order_number);
        $payer = array_filter([
            'name' => $this->cut($this->full_name(), GlobalpaymentsConstant::MAX_NAME_LENGTH),
            'email' => $this->cut($this->email(), GlobalpaymentsConstant::MAX_EMAIL_LENGTH),
        ]);
        $payer['billing_address'] = $this->billing_address('line_');

        return [
            'account_name' => $account_name,
            'type' => GlobalpaymentsConstant::LINK_TYPE,
            'name' => $this->cut($name, GlobalpaymentsConstant::MAX_NAME_LENGTH),
            'description' => $this->cut($this->product_names(), GlobalpaymentsConstant::MAX_DESCRIPTION_LENGTH),
            'reference' => $attempt,
            'payer' => $payer,
            'order' => [
                'amount' => $this->amount(),
                'currency' => $this->currency(),
                'reference' => $attempt,
                'transaction_configuration' => array_filter([
                    'channel' => GlobalpaymentsConstant::CHANNEL,
                    'country' => $this->country($account_country),
                    'capture_mode' => GlobalpaymentsConstant::CAPTURE_AUTO,
                    'allowed_payment_methods' => [GlobalpaymentsConstant::METHOD_CARD],
                ]),
            ],
            'notifications' => $urls,
        ];
    }

    /**
     * Build the billing address. The hosted page names its lines line_1, and 3-D Secure names them
     * line1. The hosted page requires all three lines, so an empty line repeats the city or state.
     *
     * @param string $line_prefix
     * @return array<string, string>
     */
    public function billing_address(string $line_prefix): array
    {
        $city = $this->first_value(['billing_city', 'shipping_city']);
        $lines = [
            $this->first_value(['billing_address_line1', 'shipping_address_line1']),
            $this->first_value(['billing_address_line2', 'shipping_address_line2']) ?: $city,
            $this->first_value(['billing_state', 'shipping_state']) ?: $city,
        ];
        $address = [];

        foreach ($lines as $index => $line) {
            $address[$line_prefix . ($index + 1)] = $this->cut($line);
        }

        return $address + [
            'city' => $this->cut($city),
            'postal_code' => $this->cut($this->first_value(['billing_postal_code', 'shipping_postal_code']), GlobalpaymentsConstant::MAX_POSTCODE_LENGTH),
            'country' => strtoupper($this->first_value(['billing_country', 'shipping_country', 'customer_country'])),
        ];
    }

    /**
     * @return string
     */
    public function email(): string
    {
        return $this->first_value(['billing_email', 'shipping_email', 'customer_email']);
    }

    /**
     * @return string
     */
    public function full_name(): string
    {
        return trim(
            $this->first_value(['billing_first_name', 'shipping_first_name', 'customer_first_name'])
            . ' '
            . $this->first_value(['billing_last_name', 'shipping_last_name', 'customer_last_name'])
        );
    }

    /**
     * Get the numeric country code that 3-D Secure wants, or the alpha-2 code when it is unknown.
     *
     * @return string
     */
    public function numeric_country(): string
    {
        $code = strtoupper($this->first_value(['billing_country', 'shipping_country', 'customer_country']));
        $entry = $code === '' ? null : CountryData::find_index_entry($code);

        return (string) ($entry['numeric_code'] ?? $code);
    }

    /**
     * @return string
     */
    protected function product_names(): string
    {
        $names = [];

        foreach ($this->order->items as $item) {
            $names[] = (string) $item->product_name;
        }

        return implode(', ', $names);
    }

    /**
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function first_value(array $attributes): string
    {
        foreach ($attributes as $attribute) {
            $value = (string) $this->order->{$attribute};

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param string $value
     * @param int    $limit
     * @return string
     */
    protected function cut(string $value, int $limit = GlobalpaymentsConstant::MAX_FIELD_LENGTH): string
    {
        return mb_substr($value, 0, $limit);
    }
}

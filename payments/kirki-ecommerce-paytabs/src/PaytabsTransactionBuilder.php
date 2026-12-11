<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the PayTabs request payloads for a store order.
 *
 * PayTabs takes a decimal amount, which is sent at the currency's own scale.
 */
class PaytabsTransactionBuilder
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
     * Build the payload that creates a hosted payment page.
     *
     * @param string $reference    The attempt reference, sent as the cart ID.
     * @param string $return_url   The URL that PayTabs posts the customer back to.
     * @param string $callback_url The URL that PayTabs posts the result to.
     * @return array<string, mixed>
     */
    public function build_sale(string $reference, string $return_url, string $callback_url): array
    {
        $payload = array_merge(
            $this->transaction(PaytabsConstant::TRAN_TYPE_SALE, $reference, (int) $this->order->invoiced_total, $this->order_title()),
            [
                'return' => $return_url,
                'callback' => $callback_url,
                'hide_shipping' => true,
            ]
        );

        $customer = $this->customer();

        if ($customer) {
            $payload['customer_details'] = $customer;
        }

        return $payload;
    }

    /**
     * Build the payload that refunds a payment.
     *
     * @param string $reference    The refund reference, sent as the cart ID.
     * @param string $tran_ref     The transaction reference of the payment.
     * @param int    $minor        The refund amount in minor units.
     * @param string $callback_url The URL that PayTabs posts the result to.
     * @return array<string, mixed>
     */
    public function build_refund(string $reference, string $tran_ref, int $minor, string $callback_url): array
    {
        /* translators: %s: order number. */
        $description = sprintf(__('Refund for order #%s', 'kirki-ecommerce-paytabs'), (string) $this->order->order_number);

        return array_merge(
            $this->transaction(PaytabsConstant::TRAN_TYPE_REFUND, $reference, $minor, $description),
            [
                'tran_ref' => $tran_ref,
                'callback' => $callback_url,
            ]
        );
    }

    /**
     * Build the fields that every transaction needs.
     *
     * @param string $type        sale or refund.
     * @param string $reference   The cart ID.
     * @param int    $minor       The amount in minor units of the order currency.
     * @param string $description The description.
     * @return array<string, mixed>
     */
    protected function transaction(string $type, string $reference, int $minor, string $description): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        return [
            'tran_type' => $type,
            'tran_class' => PaytabsConstant::TRAN_CLASS,
            'cart_id' => $reference,
            'cart_description' => mb_substr($description, 0, PaytabsConstant::MAX_DESCRIPTION_LENGTH),
            'cart_currency' => $currency,
            'cart_amount' => (float) (string) Money::from_minor($minor, $currency)->getAmount(),
        ];
    }

    /**
     * Build the customer details, from the billing address, then the shipping address, then the
     * customer. A value that PayTabs would refuse is left out, and PayTabs asks the customer for it.
     *
     * @return array<string, string>
     */
    protected function customer(): array
    {
        $state = $this->first_value(['billing_state', 'shipping_state']);
        $country = strtoupper($this->first_value(['billing_country', 'shipping_country']));

        $customer = [
            'name' => $this->text($this->full_name()),
            'email' => $this->first_value(['billing_email', 'shipping_email', 'customer_email']),
            'phone' => $this->first_value(['billing_phone', 'shipping_phone', 'customer_phone']),
            'street1' => $this->text($this->first_value(['billing_address_line1', 'shipping_address_line1'])),
            'city' => $this->text($this->first_value(['billing_city', 'shipping_city'])),
            'state' => mb_strlen($state) === PaytabsConstant::STATE_LENGTH ? strtoupper($state) : '',
            'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : '',
            'zip' => $this->first_value(['billing_postal_code', 'shipping_postal_code']),
        ];

        return array_filter($customer, fn($value) => $value !== '');
    }

    /**
     * Cut a free text value to the PayTabs limits, or leave it out when it is too short.
     *
     * @param string $value The value.
     * @return string
     */
    protected function text(string $value): string
    {
        return mb_strlen($value) < PaytabsConstant::MIN_FIELD_LENGTH ? '' : mb_substr($value, 0, PaytabsConstant::MAX_FIELD_LENGTH);
    }

    /**
     * Get the first full name of the billing address, the shipping address, or the customer.
     *
     * @return string
     */
    protected function full_name(): string
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $name = trim(trim((string) $this->order->{$prefix . '_first_name'}) . ' ' . trim((string) $this->order->{$prefix . '_last_name'}));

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

    /**
     * Get the title of the order, shown on the PayTabs page.
     *
     * @return string
     */
    protected function order_title(): string
    {
        /* translators: %s: order number. */
        return sprintf(__('Order #%s', 'kirki-ecommerce-paytabs'), (string) $this->order->order_number);
    }
}

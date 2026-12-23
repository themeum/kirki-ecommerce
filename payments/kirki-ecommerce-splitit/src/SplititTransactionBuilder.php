<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Splitit payment-link payload for a store order.
 *
 * The store keeps integer minor units. Splitit takes the amount as a string, so the amount is sent
 * at the currency's own scale ("10.50" for 1050 USD cents, "1000" for 1000 JPY).
 */
class SplititTransactionBuilder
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
     * Convert an amount in minor units to the decimal string that Splitit takes.
     *
     * @param int    $minor    The amount in minor units.
     * @param string $currency The ISO currency code.
     * @return string
     */
    public static function decimal_amount(int $minor, string $currency): string
    {
        return (string) Money::from_minor($minor, strtoupper($currency))->getAmount();
    }

    /**
     * Build the payment-link payload.
     *
     * @param string                $reference The attempt reference, sent as the merchant order reference.
     * @param array<string, string> $urls      The return URLs, keyed "success", "failure" and "cancel".
     * @return array<string, mixed>
     */
    public function build_payment_link(string $reference, array $urls): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        return [
            'Amount' => static::decimal_amount((int) $this->order->invoiced_total, $currency),
            'Currency' => $currency,
            'AutoCapture' => true,
            'MerchantOrderReference' => $reference,
            'PurchaseMethod' => SplititConstant::PURCHASE_METHOD_ECOMMERCE,
            'ShopperDetails' => $this->shopper(),
            'RedirectUrls' => [
                'SuccessUrl' => $urls['success'] ?? '',
                'FailureUrl' => $urls['failure'] ?? '',
                'CancelUrl' => $urls['cancel'] ?? '',
            ],
        ];
    }

    /**
     * Build the shopper details. Splitit needs a last name and an email. The name comes from the
     * billing address, then the shipping address, then the customer. A single name is the last name.
     * The phone number and the billing address are sent only when they are usable.
     *
     * @return array<string, mixed>
     */
    protected function shopper(): array
    {
        [$first_name, $last_name] = $this->names();

        $shopper = [
            'FirstName' => $first_name,
            'LastName' => $last_name,
            'Email' => $this->first_value(['billing_email', 'shipping_email', 'customer_email']),
            'PhoneNumber' => $this->phone(['billing_phone', 'shipping_phone', 'customer_phone']),
        ];

        $address = $this->address();

        if ($address) {
            $shopper['BillingAddress'] = $address;
        }

        return array_filter($shopper, fn($value) => $value !== '' && $value !== []);
    }

    /**
     * Get the first name and the last name of the first address that has a name.
     *
     * @return array{0: string, 1: string}
     */
    protected function names(): array
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $first = trim((string) $this->order->{$prefix . '_first_name'});
            $last = trim((string) $this->order->{$prefix . '_last_name'});

            if ($first !== '' || $last !== '') {
                return $last !== '' ? [$first, $last] : ['', $first];
            }
        }

        return ['', ''];
    }

    /**
     * Get the billing address, or the shipping address when the billing address is not complete.
     * Splitit requires a postal code and a country (checked in the sandbox). A street is optional.
     * An address without a postal code or a country is not sent.
     *
     * @return array<string, string>
     */
    protected function address(): array
    {
        foreach (['billing', 'shipping'] as $prefix) {
            $line1 = trim((string) $this->order->{$prefix . '_address_line1'});
            $postal_code = trim((string) $this->order->{$prefix . '_postal_code'});
            $country = trim((string) $this->order->{$prefix . '_country'});

            if ($postal_code === '' || $country === '') {
                continue;
            }

            return array_filter([
                'Line1' => $line1,
                'Line2' => trim((string) $this->order->{$prefix . '_address_line2'}),
                'City' => trim((string) $this->order->{$prefix . '_city'}),
                'State' => trim((string) $this->order->{$prefix . '_state'}),
                'PostalCode' => $postal_code,
                'Country' => $country,
            ], fn($value) => $value !== '');
        }

        return [];
    }

    /**
     * Get the first phone number that looks like a phone number, with no spaces or punctuation.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function phone(array $attributes): string
    {
        $phone = (string) preg_replace('/[\s().-]+/', '', $this->first_value($attributes));

        return preg_match(SplititConstant::PHONE_PATTERN, $phone) ? $phone : '';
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

<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Xendit payment session payload for a store order.
 *
 * The store keeps integer minor units. Xendit takes a number in the currency's own scale, so the
 * amount is sent as a decimal (10.50 for 1050 PHP cents, 1000 for 1000 VND).
 */
class XenditTransactionBuilder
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
     * Convert an amount in minor units to the decimal number that Xendit takes.
     *
     * @param int    $minor    The amount in minor units.
     * @param string $currency The ISO currency code.
     * @return float
     */
    public static function decimal_amount(int $minor, string $currency): float
    {
        return (float) (string) Money::from_minor($minor, strtoupper($currency))->getAmount();
    }

    /**
     * Build the create-session payload.
     *
     * @param string               $reference The attempt reference.
     * @param array<string, string> $urls     The success and cancel return URLs, keyed "success" and "cancel".
     * @param string               $country   The Xendit account country code.
     * @param string               $expires_at The ISO 8601 UTC time at which the session expires.
     * @return array<string, mixed>
     */
    public function build_session(string $reference, array $urls, string $country, string $expires_at): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        $payload = [
            'reference_id' => $reference,
            'session_type' => XenditConstant::SESSION_TYPE_PAY,
            'mode' => XenditConstant::SESSION_MODE_PAYMENT_LINK,
            'amount' => static::decimal_amount((int) $this->order->invoiced_total, $currency),
            'currency' => $currency,
            'country' => $country,
            'capture_method' => XenditConstant::CAPTURE_AUTOMATIC,
            'description' => $this->cut($this->order_title(), XenditConstant::MAX_DESCRIPTION_LENGTH),
            'success_return_url' => $urls['success'] ?? '',
            'cancel_return_url' => $urls['cancel'] ?? '',
            'expires_at' => $expires_at,
        ];

        $customer = $this->customer($reference);

        if ($customer) {
            $payload['customer'] = $customer;
        }

        return $payload;
    }

    /**
     * Build the customer, from the billing address, then the shipping address, then the customer.
     * Xendit needs a name for a customer, so no name means no customer.
     *
     * @param string $reference The attempt reference, which makes the customer reference unique.
     * @return array<string, mixed>
     */
    protected function customer(string $reference): array
    {
        [$given_names, $surname] = $this->names();

        if ($given_names === '') {
            return [];
        }

        $detail = ['given_names' => $given_names];

        if ($surname !== '') {
            $detail['surname'] = $surname;
        }

        $customer = [
            'type' => XenditConstant::CUSTOMER_TYPE_INDIVIDUAL,
            'reference_id' => XenditConstant::CUSTOMER_REFERENCE_PREFIX . $reference,
            'email' => $this->cut($this->first_value(['billing_email', 'shipping_email', 'customer_email']), XenditConstant::MAX_EMAIL_LENGTH),
            'mobile_number' => $this->phone(['billing_phone', 'shipping_phone', 'customer_phone']),
            'individual_detail' => $detail,
        ];

        return array_filter($customer, fn($value) => $value !== '');
    }

    /**
     * Get the title of the order, shown on the Xendit page.
     *
     * @return string
     */
    protected function order_title(): string
    {
        /* translators: %s: order number. */
        return sprintf(__('Order #%s', 'kirki-ecommerce-xendit'), (string) $this->order->order_number);
    }

    /**
     * Get the given names and the surname of the first address that has a name. A single name is
     * sent as the given names.
     *
     * @return array{0: string, 1: string}
     */
    protected function names(): array
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $first = trim((string) $this->order->{$prefix . '_first_name'});
            $last = trim((string) $this->order->{$prefix . '_last_name'});

            if ($first !== '' || $last !== '') {
                return $first !== ''
                    ? [$this->cut($first, XenditConstant::MAX_NAME_LENGTH), $this->cut($last, XenditConstant::MAX_NAME_LENGTH)]
                    : [$this->cut($last, XenditConstant::MAX_NAME_LENGTH), ''];
            }
        }

        return ['', ''];
    }

    /**
     * Get the first phone number in E.164 form, or an empty string.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function phone(array $attributes): string
    {
        $phone = (string) preg_replace('/[\s().-]+/', '', $this->first_value($attributes));

        return preg_match(XenditConstant::PHONE_PATTERN, $phone) ? $phone : '';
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
     * Cut a value to a length limit.
     *
     * @param string $value The value.
     * @param int    $limit The maximum length.
     * @return string
     */
    protected function cut(string $value, int $limit): string
    {
        return mb_substr($value, 0, $limit);
    }
}

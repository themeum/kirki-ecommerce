<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\CountryData;

defined('ABSPATH') || exit;

/**
 * Builds the PayHere checkout form fields for a store order.
 *
 * PayHere takes the amount as decimal text with two decimals, which every supported currency has.
 */
class PayhereTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the fields for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get an amount as PayHere decimal text, for example "1050.50" or "1000.00".
     *
     * @param int    $minor    The amount in minor units.
     * @param string $currency The currency code.
     * @return string
     */
    public static function format_amount(int $minor, string $currency): string
    {
        return (string) Money::from_minor($minor, strtoupper($currency))->getAmount();
    }

    /**
     * Build the checkout form fields, without the `hash`.
     *
     * @param string $merchant_id The PayHere merchant ID.
     * @param string $attempt_id  The attempt ID, sent as the PayHere order ID.
     * @param string $webhook_url The store URL that receives the notification and the customer return.
     * @return array<string, string>
     */
    public function build_checkout_fields(string $merchant_id, string $attempt_id, string $webhook_url): array
    {
        $currency = strtoupper((string) $this->order->currency_code);
        $prefixes = ['billing', 'shipping', 'customer'];

        $fields = [
            'merchant_id' => $merchant_id,
            'return_url' => $this->return_url($webhook_url, PayhereConstant::RETURN_SUCCESS),
            'cancel_url' => $this->return_url($webhook_url, PayhereConstant::RETURN_CANCEL),
            'notify_url' => $webhook_url,
            'order_id' => $attempt_id,
            /* translators: %s: order number. */
            'items' => $this->clean(sprintf(__('Order #%s', 'kirki-ecommerce-payhere'), (string) $this->order->order_number)),
            'currency' => $currency,
            'amount' => static::format_amount((int) $this->order->invoiced_total, $currency),
            'first_name' => $this->clean($this->first_value($prefixes, 'first_name')),
            'last_name' => $this->clean($this->first_value($prefixes, 'last_name')),
            'email' => $this->first_value($prefixes, 'email'),
            'phone' => $this->first_value($prefixes, 'phone'),
            'address' => $this->clean($this->address($prefixes)),
            'city' => $this->clean($this->first_value($prefixes, 'city')),
            'country' => $this->clean($this->country_name($this->first_value($prefixes, 'country'))),
        ];

        if (trim((string) $this->order->shipping_address_line1) !== '') {
            $fields['delivery_address'] = $this->clean($this->address(['shipping']));
            $fields['delivery_city'] = $this->clean($this->first_value(['shipping'], 'city'));
            $fields['delivery_country'] = $this->clean($this->country_name($this->first_value(['shipping'], 'country')));
        }

        return $fields;
    }

    /**
     * Get a customer return URL. PayHere sends no payment state on the return, so the URL carries
     * the store's own marker and the order UUID.
     *
     * @param string $webhook_url The store webhook URL.
     * @param string $type        One of the PayhereConstant::RETURN_* values.
     * @return string
     */
    protected function return_url(string $webhook_url, string $type): string
    {
        return add_query_arg([
            PayhereConstant::RETURN_ARGUMENT => $type,
            PayhereConstant::ORDER_ARGUMENT => (string) $this->order->uuid,
        ], $webhook_url);
    }

    /**
     * Get the first value that exists in the order, in the order of the given prefixes.
     *
     * @param string[] $prefixes  The order attribute prefixes, in order of preference.
     * @param string   $attribute The attribute name without its prefix.
     * @return string
     */
    protected function first_value(array $prefixes, string $attribute): string
    {
        foreach ($prefixes as $prefix) {
            $value = trim((string) $this->order->{$prefix . '_' . $attribute});

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Get the first address that exists, as line 1 and line 2 in one value.
     *
     * @param string[] $prefixes The order attribute prefixes, in order of preference.
     * @return string
     */
    protected function address(array $prefixes): string
    {
        foreach ($prefixes as $prefix) {
            $line1 = trim((string) $this->order->{$prefix . '_address_line1'});

            if ($line1 === '') {
                continue;
            }

            $line2 = trim((string) $this->order->{$prefix . '_address_line2'});

            return $line2 === '' ? $line1 : $line1 . ', ' . $line2;
        }

        return '';
    }

    /**
     * Get the name of a country from its code. PayHere takes the name, for example "Sri Lanka".
     *
     * @param string $code The country code.
     * @return string
     */
    protected function country_name(string $code): string
    {
        return $code === '' ? '' : (string) (CountryData::get_country_name($code) ?? $code);
    }

    /**
     * Clean a free text value. PayHere refuses a payment whose values hold emojis, script tags or
     * script content, so the form leaves them out.
     *
     * @param string $value The value.
     * @return string
     */
    protected function clean(string $value): string
    {
        $value = wp_strip_all_tags($value);
        $value = (string) preg_replace(PayhereConstant::UNSUPPORTED_CHARACTERS_PATTERN, '', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}

<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds Afterpay checkout payloads and amounts from an order.
 */
class AfterpayTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the Afterpay payload for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get an amount as Afterpay Money. Every Afterpay currency has two decimals.
     *
     * @param int    $amount   The amount in minor units.
     * @param string $currency The currency code.
     * @return array<string, string>
     */
    public static function money(int $amount, string $currency): array
    {
        $currency = strtoupper($currency);

        return [
            'amount' => (string) Money::from_minor($amount, $currency)->getAmount(),
            'currency' => $currency,
        ];
    }

    /**
     * Get the order total as Afterpay Money.
     *
     * @return array<string, string>
     */
    public function total(): array
    {
        return static::money((int) $this->order->invoiced_total, (string) $this->order->currency_code);
    }

    /**
     * Build the Create Checkout payload.
     *
     * @param string $confirm_url The URL that Afterpay returns an approving customer to.
     * @param string $cancel_url  The URL for a customer who cancels.
     * @return array<string, mixed>
     */
    public function build_checkout(string $confirm_url, string $cancel_url): array
    {
        $payload = [
            'amount' => $this->total(),
            'consumer' => $this->consumer(),
            'merchant' => [
                'redirectConfirmUrl' => $confirm_url,
                'redirectCancelUrl' => $cancel_url,
            ],
            'merchantReference' => $this->cut((string) $this->order->uuid, AfterpayConstant::MAX_REFERENCE_LENGTH),
        ];

        $billing = $this->contact('billing');
        $shipping = $this->contact('shipping');
        $items = $this->items();

        if ($billing) {
            $payload['billing'] = $billing;
        }

        if ($shipping) {
            $payload['shipping'] = $shipping;
        }

        if ($items) {
            $payload['items'] = $items;
        }

        if ((int) $this->order->invoiced_shipping_total > 0) {
            $payload['shippingAmount'] = static::money((int) $this->order->invoiced_shipping_total, (string) $this->order->currency_code);
        }

        return $payload;
    }

    /**
     * Build the consumer: email is required, the other fields are sent when the order has them.
     *
     * @return array<string, string>
     */
    protected function consumer(): array
    {
        $consumer = [
            'email' => $this->cut($this->first_value(['billing_email', 'shipping_email', 'customer_email'])),
            'givenNames' => $this->cut($this->first_value(['billing_first_name', 'shipping_first_name', 'customer_first_name'])),
            'surname' => $this->cut($this->first_value(['billing_last_name', 'shipping_last_name', 'customer_last_name'])),
            'phoneNumber' => $this->cut($this->first_value(['billing_phone', 'shipping_phone', 'customer_phone']), AfterpayConstant::MAX_PHONE_LENGTH),
        ];

        return array_filter($consumer, fn($value) => $value !== '');
    }

    /**
     * Build an Afterpay Contact from the billing or shipping address. Afterpay requires the name,
     * line 1, city, region, postcode and country of a Contact, so an incomplete address is left out.
     *
     * @param string $prefix "billing" or "shipping".
     * @return array<string, string>|null
     */
    protected function contact(string $prefix): ?array
    {
        $contact = [
            'name' => $this->cut(trim($this->value($prefix . '_first_name') . ' ' . $this->value($prefix . '_last_name'))),
            'line1' => $this->cut($this->value($prefix . '_address_line1'), AfterpayConstant::MAX_ADDRESS_LENGTH),
            'area1' => $this->cut($this->value($prefix . '_city'), AfterpayConstant::MAX_ADDRESS_LENGTH),
            'region' => $this->cut($this->value($prefix . '_state'), AfterpayConstant::MAX_ADDRESS_LENGTH),
            'postcode' => $this->cut($this->value($prefix . '_postal_code'), AfterpayConstant::MAX_ADDRESS_LENGTH),
            'countryCode' => strtoupper($this->value($prefix . '_country')),
        ];

        if (in_array('', $contact, true)) {
            return null;
        }

        $line2 = $this->cut($this->value($prefix . '_address_line2'), AfterpayConstant::MAX_ADDRESS_LENGTH);
        $phone = $this->cut($this->value($prefix . '_phone'), AfterpayConstant::MAX_PHONE_LENGTH);

        if ($line2 !== '') {
            $contact['line2'] = $line2;
        }

        if ($phone !== '') {
            $contact['phoneNumber'] = $phone;
        }

        return $contact;
    }

    /**
     * Build the items, at most 100. The price of an item is its unit price.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function items(): array
    {
        $items = [];
        $currency = (string) $this->order->currency_code;

        foreach ($this->order->items ?? [] as $item) {
            if (count($items) >= AfterpayConstant::MAX_ITEMS) {
                break;
            }

            $entry = [
                'name' => $this->cut((string) $item->product_name),
                'quantity' => max(1, (int) $item->quantity),
                'price' => static::money((int) $item->invoiced_price, $currency),
            ];

            $sku = $this->cut((string) $item->sku, AfterpayConstant::MAX_SKU_LENGTH);

            if ($sku !== '') {
                $entry['sku'] = $sku;
            }

            $items[] = $entry;
        }

        return $items;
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
            $value = $this->value($attribute);

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Get one order attribute as trimmed text.
     *
     * @param string $attribute The order attribute name.
     * @return string
     */
    protected function value(string $attribute): string
    {
        return trim((string) $this->order->{$attribute});
    }

    /**
     * Cut a value to a length limit.
     *
     * @param string $value The value.
     * @param int    $limit The maximum length.
     * @return string
     */
    protected function cut(string $value, int $limit = AfterpayConstant::MAX_NAME_LENGTH): string
    {
        return mb_substr($value, 0, $limit);
    }
}

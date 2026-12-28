<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Revolut order payload for a store order.
 *
 * Amounts are integers in minor units, which is what the store keeps and what Revolut takes.
 */
class RevolutTransactionBuilder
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
     * Build the create-order payload.
     *
     * @param string $reference    The attempt reference.
     * @param string $redirect_url The URL that Revolut opens after a successful payment.
     * @return array<string, mixed>
     */
    public function build_order(string $reference, string $redirect_url): array
    {
        $payload = [
            'amount' => (int) $this->order->invoiced_total,
            'currency' => strtoupper((string) $this->order->currency_code),
            'description' => $this->order_title(),
            'merchant_order_data' => ['reference' => $reference],
            'redirect_url' => $redirect_url,
            'expire_pending_after' => RevolutConstant::EXPIRE_PENDING_AFTER,
            'line_items' => $this->line_items(),
        ];

        $customer = $this->customer();

        if ($customer) {
            $payload['customer'] = $customer;
        }

        $shipping = $this->shipping();

        if ($shipping) {
            $payload['shipping'] = $shipping;
        }

        return $payload;
    }

    /**
     * Build the line items: one per product and one for shipping, when they add up to the order
     * total. Revolut refuses lines that do not, so otherwise one line holds the order total.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function line_items(): array
    {
        $lines = [];

        foreach ($this->order->items ?? [] as $item) {
            $lines[] = $this->line(
                (string) $item->product_name,
                $item->is_physical_product ? RevolutConstant::LINE_TYPE_PHYSICAL : RevolutConstant::LINE_TYPE_SERVICE,
                max(1, (int) $item->quantity),
                (int) $item->invoiced_price,
                (int) $item->invoiced_total
            );
        }

        $shipping_total = (int) $this->order->invoiced_shipping_total;

        if ($shipping_total > 0) {
            $lines[] = $this->line(__('Shipping', 'kirki-ecommerce-revolut'), RevolutConstant::LINE_TYPE_SERVICE, 1, $shipping_total, $shipping_total);
        }

        $order_total = (int) $this->order->invoiced_total;

        if ($lines && array_sum(array_column($lines, 'total_amount')) === $order_total) {
            return $lines;
        }

        return [$this->line($this->order_title(), RevolutConstant::LINE_TYPE_SERVICE, 1, $order_total, $order_total)];
    }

    /**
     * Build one line item.
     *
     * @param string $name       The line name.
     * @param string $type       physical or service.
     * @param int    $quantity   The number of units.
     * @param int    $unit_price The price of one unit, in minor units.
     * @param int    $total      The line total with taxes and discounts, in minor units.
     * @return array<string, mixed>
     */
    protected function line(string $name, string $type, int $quantity, int $unit_price, int $total): array
    {
        return [
            'name' => $this->cut($name, RevolutConstant::MAX_NAME_LENGTH),
            'type' => $type,
            'quantity' => ['value' => $quantity],
            'unit_price_amount' => max(0, $unit_price),
            'total_amount' => $total,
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
            'full_name' => $this->cut($this->full_name(['billing', 'shipping', 'customer']), RevolutConstant::MAX_NAME_LENGTH),
            'email' => $this->first_value(['billing_email', 'shipping_email', 'customer_email']),
            'phone' => $this->phone(['billing_phone', 'shipping_phone', 'customer_phone']),
        ];

        return array_filter($customer, fn($value) => $value !== '');
    }

    /**
     * Build the shipping details. Revolut requires street, city, country and postcode, and an email
     * or a phone for the contact, so an incomplete address is left out.
     *
     * @return array<string, mixed>
     */
    protected function shipping(): array
    {
        $address = [
            'street_line_1' => $this->address_value('shipping_address_line1'),
            'street_line_2' => $this->address_value('shipping_address_line2'),
            'region' => $this->address_value('shipping_state'),
            'city' => $this->address_value('shipping_city'),
            'country_code' => strtoupper(trim((string) $this->order->shipping_country)),
            'postcode' => $this->address_value('shipping_postal_code'),
        ];

        $contact = array_filter([
            'name' => $this->cut($this->full_name(['shipping', 'billing']), RevolutConstant::MAX_NAME_LENGTH),
            'email' => $this->first_value(['shipping_email', 'billing_email', 'customer_email']),
            'phone' => $this->phone(['shipping_phone', 'billing_phone', 'customer_phone']),
        ], fn($value) => $value !== '');

        $is_complete = $address['street_line_1'] !== ''
            && $address['city'] !== ''
            && $address['postcode'] !== ''
            && preg_match('/^[A-Z]{2}$/', $address['country_code'])
            && (isset($contact['email']) || isset($contact['phone']));

        if (!$is_complete) {
            return [];
        }

        return [
            'address' => array_filter($address, fn($value) => $value !== ''),
            'contact' => $contact,
        ];
    }

    /**
     * Get the title of the order, shown on the Revolut page.
     *
     * @return string
     */
    protected function order_title(): string
    {
        /* translators: %s: order number. */
        return sprintf(__('Order #%s', 'kirki-ecommerce-revolut'), (string) $this->order->order_number);
    }

    /**
     * Get the first full name from a list of address prefixes.
     *
     * @param string[] $prefixes The prefixes (billing, shipping, customer), in order of preference.
     * @return string
     */
    protected function full_name(array $prefixes): string
    {
        foreach ($prefixes as $prefix) {
            $name = trim(trim((string) $this->order->{$prefix . '_first_name'}) . ' ' . trim((string) $this->order->{$prefix . '_last_name'}));

            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * Get the first phone number in E.164 form, or an empty string. Revolut takes no other form.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function phone(array $attributes): string
    {
        $phone = (string) preg_replace('/[\s().-]+/', '', $this->first_value($attributes));

        return preg_match(RevolutConstant::PHONE_PATTERN, $phone) ? $phone : '';
    }

    /**
     * Get one shipping address value, cut to the Revolut limit.
     *
     * @param string $attribute The order attribute name.
     * @return string
     */
    protected function address_value(string $attribute): string
    {
        return $this->cut(trim((string) $this->order->{$attribute}), RevolutConstant::MAX_ADDRESS_LENGTH);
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
